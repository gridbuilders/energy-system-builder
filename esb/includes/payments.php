<?php
/**
 * Commercial-tier payments (Prompt 4). Every function here is only ever
 * reached from pages gated behind is_commercial_account() - see
 * payment_settings.php and project_payment.php.
 *
 * IMPORTANT - about the actual PayPal calls: this sandbox environment's
 * outbound network is restricted to package registries and can't reach
 * api-m.paypal.com / api-m.sandbox.paypal.com, so the real "call PayPal"
 * step is stubbed out below (paypal_capture_order()) with a clearly-marked
 * mock that logs a synthetic request/response pair, exactly like the real
 * call would, and updates the project's paid_amount the same way a real
 * capture webhook/response would. To wire up the real thing:
 *   1. Allowlist api-m.paypal.com (live) and/or api-m.sandbox.paypal.com
 *      (sandbox) for outbound requests.
 *   2. Replace the body of paypal_capture_order() with the real PayPal
 *      Orders API v2 flow: POST /v2/oauth2/token (client_credentials grant
 *      using paypal_client_id/paypal_client_secret) -> POST /v2/checkout/
 *      orders (Create Order) -> customer approves in the PayPal-hosted
 *      button/iframe -> POST /v2/checkout/orders/{id}/capture (Capture).
 *   3. Keep the log_payment_event() calls around each real HTTP call -
 *      that's the audit trail the Prompt asked for, and it's already
 *      wired into project_payment.php.
 */

function get_payment_settings(int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM payment_settings WHERE user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

function save_payment_settings(int $userId, string $clientId, string $clientSecret, string $mode): void
{
    $existing = get_payment_settings($userId);
    if ($existing) {
        $stmt = db()->prepare('UPDATE payment_settings SET paypal_client_id = ?, paypal_client_secret = ?, paypal_mode = ? WHERE user_id = ?');
        $stmt->execute([$clientId, $clientSecret, $mode, $userId]);
    } else {
        $stmt = db()->prepare('INSERT INTO payment_settings (user_id, paypal_client_id, paypal_client_secret, paypal_mode) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $clientId, $clientSecret, $mode]);
    }
}

function paypal_is_configured(?array $settings): bool
{
    return !empty($settings['paypal_client_id']) && !empty($settings['paypal_client_secret']);
}

/**
 * Logs a raw request/response for audit purposes. $payload is redacted of
 * any 'client_secret'/'secret'/'access_token' keys before being stored -
 * never log credentials or bearer tokens in plaintext, even in a private
 * admin-only log.
 */
function log_payment_event(int $userId, ?int $projectId, string $direction, string $endpoint, ?int $httpStatus, array $payload): void
{
    foreach (['client_secret', 'secret', 'access_token'] as $sensitiveKey) {
        if (isset($payload[$sensitiveKey])) {
            $payload[$sensitiveKey] = '[redacted]';
        }
    }
    $stmt = db()->prepare('INSERT INTO payment_logs (user_id, project_id, direction, endpoint, http_status, payload) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $projectId, $direction, $endpoint, $httpStatus, json_encode($payload, JSON_PRETTY_PRINT)]);
}

function list_payment_logs(int $userId, ?int $projectId = null, int $limit = 100): array
{
    if ($projectId) {
        $stmt = db()->prepare('SELECT * FROM payment_logs WHERE user_id = ? AND project_id = ? ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $projectId, PDO::PARAM_INT);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    } else {
        $stmt = db()->prepare('SELECT * FROM payment_logs WHERE user_id = ? ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * STUBBED PayPal capture (see file docblock). Simulates the tail end of
 * the PayPal Orders API flow: logs a synthetic "capture request", a
 * synthetic "capture response", then marks the project paid. Swap the
 * body out for a real HTTP call per the docblock above when this app has
 * network access to PayPal.
 */
function paypal_capture_order(int $userId, array $project, float $amount): array
{
    $settings = get_payment_settings($userId);
    if (!paypal_is_configured($settings)) {
        return ['ok' => false, 'error' => 'PayPal isn\'t configured yet - add your Client ID/Secret in Payment Settings first.'];
    }

    $fakeOrderId = 'SIMULATED-' . strtoupper(bin2hex(random_bytes(6)));
    $endpoint = '/v2/checkout/orders/' . $fakeOrderId . '/capture';

    log_payment_event($userId, $project['id'], 'request', $endpoint, null, [
        'mode' => $settings['paypal_mode'],
        'amount' => number_format($amount, 2),
        'currency' => 'USD',
        'note' => 'SIMULATED - no real network call was made. See includes/payments.php docblock.',
    ]);

    // In production this is where the real HTTP capture call and its JSON
    // response would go. We simulate a successful capture here.
    $response = [
        'id' => $fakeOrderId,
        'status' => 'COMPLETED',
        'amount' => number_format($amount, 2),
        'currency' => 'USD',
        'note' => 'SIMULATED - no real network call was made. See includes/payments.php docblock.',
    ];
    log_payment_event($userId, $project['id'], 'response', $endpoint, 200, $response);

    $newPaid = min((float) $project['total_amount'], (float) $project['paid_amount'] + $amount);
    $newStatus = $newPaid >= (float) $project['total_amount'] ? 'paid' : 'partial';
    $stmt = db()->prepare('UPDATE projects SET paid_amount = ?, payment_status = ?, payment_method = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([$newPaid, $newStatus, 'paypal', $project['id']]);

    return ['ok' => true, 'order_id' => $fakeOrderId, 'paid_amount' => $newPaid, 'payment_status' => $newStatus];
}

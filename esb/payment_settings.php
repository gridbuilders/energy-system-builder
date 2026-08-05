<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if (!is_commercial_account($user)) {
    flash_set('error', 'Payments is a commercial-tier feature. Switch your account to Commercial in Account Settings to use it.');
    redirect('account_settings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $clientId = trim($_POST['paypal_client_id'] ?? '');
    $clientSecret = trim($_POST['paypal_client_secret'] ?? '');
    $mode = $_POST['paypal_mode'] ?? 'sandbox';
    if (!in_array($mode, ['sandbox', 'live'], true)) {
        $mode = 'sandbox';
    }
    save_payment_settings($user['id'], $clientId, $clientSecret, $mode);
    flash_set('success', 'Payment settings saved.');
    redirect('payment_settings.php');
}

$settings = get_payment_settings($user['id']) ?? ['paypal_client_id' => '', 'paypal_client_secret' => '', 'paypal_mode' => 'sandbox'];
$logs = list_payment_logs($user['id'], null, 50);

$pageTitle = 'Payment Settings';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-2xl">
  <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
    This reference build simulates the actual PayPal API call (no live network call is made) so you can exercise the
    full flow end-to-end - see the code comments in <code>includes/payments.php</code> for exactly what to swap in
    once you're ready to go live.
  </div>

  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">PayPal Vendor Account</h2>
    <form method="post" class="space-y-4 p-5">
      <?= csrf_field() ?>
      <div>
        <label class="lbl">Client ID</label>
        <input type="text" name="paypal_client_id" value="<?= e($settings['paypal_client_id']) ?>" class="field" autocomplete="off">
      </div>
      <div>
        <label class="lbl">Client Secret</label>
        <input type="password" name="paypal_client_secret" value="<?= e($settings['paypal_client_secret']) ?>" class="field" autocomplete="off">
        <p class="mt-1 text-xs text-slate-400">Stored as-is in this reference build. In production, keep this out of the database (env var/secrets manager) instead.</p>
      </div>
      <div>
        <label class="lbl">Mode</label>
        <select name="paypal_mode" class="field">
          <option value="sandbox" <?= $settings['paypal_mode'] === 'sandbox' ? 'selected' : '' ?>>Sandbox (testing)</option>
          <option value="live" <?= $settings['paypal_mode'] === 'live' ? 'selected' : '' ?>>Live</option>
        </select>
      </div>
      <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
    </form>
  </section>

  <section class="curve mt-6 border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Recent API Log</h2>
    <?php if (empty($logs)): ?>
    <p class="p-5 text-sm text-slate-400">No requests logged yet - they'll show up here once a payment is processed.</p>
    <?php else: ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($logs as $log): ?>
      <details class="p-4">
        <summary class="cursor-pointer text-sm">
          <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium <?= $log['direction'] === 'request' ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700' ?>">
            <?= e(ucfirst($log['direction'])) ?>
          </span>
          <span class="ml-2 font-mono text-xs text-slate-500"><?= e($log['endpoint']) ?></span>
          <span class="ml-2 text-xs text-slate-400"><?= e(date('M j, Y g:i A', strtotime($log['created_at']))) ?></span>
        </summary>
        <pre class="mt-2 overflow-x-auto rounded-lg bg-slate-50 p-3 text-xs text-slate-700"><?= e($log['payload']) ?></pre>
      </details>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

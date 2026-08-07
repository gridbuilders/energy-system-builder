<?php
/**
 * Real Estate: the fixed physical property (the "noun" that can't move).
 * Contacts and Systems may change over time, but the Real Estate stays put.
 * A System is now assigned to a Real Estate (systems.real_estate_id) rather
 * than owning its own address - see migration 010.
 *
 * PSH/location_id intentionally still lives on `inputs`, not here yet -
 * see the note in migration 010 for why that's a deliberately separate,
 * later step (Real Estate Parts, Sprint 4).
 */

function get_owned_real_estate(int $realEstateId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM real_estate WHERE id = ? AND user_id = ?');
    $stmt->execute([$realEstateId, $userId]);
    return $stmt->fetch() ?: null;
}

function list_user_real_estate(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM real_estate WHERE user_id = ? ORDER BY updated_at DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * The concatenated street address ("123 Main St Unit 4, Rincón, PR 00677,
 * United States"), or '' if no address fields are set at all.
 */
function real_estate_address_line(array $realEstate): string
{
    $line1 = trim($realEstate['street_number'] . ' ' . $realEstate['street_name']);
    if (trim($realEstate['unit']) !== '') {
        $line1 = trim($line1 . ' Unit ' . $realEstate['unit']);
    }
    $cityStateZip = trim(implode(', ', array_filter([
        $realEstate['city'],
        trim($realEstate['state'] . ' ' . $realEstate['zip']),
    ], fn($s) => trim($s) !== '')));

    $parts = array_filter([$line1, $cityStateZip, $realEstate['country']], fn($s) => trim((string) $s) !== '');
    return implode(', ', $parts);
}

/** The address if one is set, otherwise the Real Estate's own name/label as a fallback. */
function real_estate_display_label(array $realEstate): string
{
    $address = real_estate_address_line($realEstate);
    if ($address !== '') {
        return $address;
    }
    return trim($realEstate['name']) !== '' ? $realEstate['name'] : '(unnamed real estate)';
}

/** The Contact assigned to a Real Estate, or null if none is set / it was deleted. */
function get_real_estate_contact(array $realEstate): ?array
{
    if (empty($realEstate['contact_id'])) {
        return null;
    }
    return fetch_by_id('contacts', (int) $realEstate['contact_id']);
}

/** Every System (owned by $userId) currently assigned to a given Real Estate. */
function get_real_estate_systems(int $realEstateId, int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM systems WHERE real_estate_id = ? AND user_id = ? ORDER BY updated_at DESC');
    $stmt->execute([$realEstateId, $userId]);
    return $stmt->fetchAll();
}

/**
 * Binds the "Mutually Exclusive Roles" fields (is_consumer/is_producer,
 * usage/production share, usage_priority) the same way for both create and
 * update, so a caller (like resolve_real_estate_id()'s auto-provisioning
 * path in system.php) that doesn't pass any of these just gets sensible
 * defaults - a fresh property defaults to "produces and consumes its own
 * power" with no share/priority set until it's actually put on a
 * microgrid.
 */
function real_estate_role_bindings(array $details): array
{
    $clamp1to4 = function ($v) {
        if ($v === null || $v === '') {
            return null;
        }
        return max(1, min(4, (int) $v));
    };
    return [
        'is_consumer' => !empty($details['is_consumer']) ? 1 : 0,
        'is_producer' => !empty($details['is_producer']) ? 1 : 0,
        'usage_share_percent' => ($details['usage_share_percent'] ?? '') !== '' ? (float) $details['usage_share_percent'] : null,
        'production_share_percent' => ($details['production_share_percent'] ?? '') !== '' ? (float) $details['production_share_percent'] : null,
        'usage_priority' => $clamp1to4($details['usage_priority'] ?? null),
    ];
}

function create_real_estate(int $userId, array $details): int
{
    $contactId = !empty($details['contact_id']) ? (int) $details['contact_id'] : null;
    if ($contactId !== null && !get_owned_contact($contactId, $userId)) {
        $contactId = null;
    }
    // Defaults match the DB column defaults (consumer + producer both on)
    // for callers - like the auto-provisioning path in system.php - that
    // don't pass role fields at all.
    $roles = real_estate_role_bindings($details + ['is_consumer' => true, 'is_producer' => true]);
    $stmt = db()->prepare('INSERT INTO real_estate
        (user_id, name, street_number, street_name, unit, city, state, zip, country, contact_id,
         is_consumer, is_producer, usage_share_percent, production_share_percent, usage_priority)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $userId,
        $details['name'] ?? '',
        $details['street_number'] ?? '',
        $details['street_name'] ?? '',
        $details['unit'] ?? '',
        $details['city'] ?? '',
        $details['state'] ?? '',
        $details['zip'] ?? '',
        $details['country'] ?? '',
        $contactId,
        $roles['is_consumer'],
        $roles['is_producer'],
        $roles['usage_share_percent'],
        $roles['production_share_percent'],
        $roles['usage_priority'],
    ]);
    return (int) db()->lastInsertId();
}

function update_real_estate(int $realEstateId, int $userId, array $details): bool
{
    if (!get_owned_real_estate($realEstateId, $userId)) {
        return false;
    }
    $contactId = !empty($details['contact_id']) ? (int) $details['contact_id'] : null;
    if ($contactId !== null && !get_owned_contact($contactId, $userId)) {
        $contactId = null;
    }
    $roles = real_estate_role_bindings($details);
    $stmt = db()->prepare('UPDATE real_estate SET
        name = :name, street_number = :street_number, street_name = :street_name, unit = :unit,
        city = :city, state = :state, zip = :zip, country = :country, contact_id = :contact_id,
        is_consumer = :is_consumer, is_producer = :is_producer,
        usage_share_percent = :usage_share_percent, production_share_percent = :production_share_percent,
        usage_priority = :usage_priority,
        updated_at = CURRENT_TIMESTAMP
        WHERE id = :id');
    $stmt->execute([
        'id' => $realEstateId,
        'name' => $details['name'] ?? '',
        'street_number' => $details['street_number'] ?? '',
        'street_name' => $details['street_name'] ?? '',
        'unit' => $details['unit'] ?? '',
        'city' => $details['city'] ?? '',
        'state' => $details['state'] ?? '',
        'zip' => $details['zip'] ?? '',
        'country' => $details['country'] ?? '',
        'contact_id' => $contactId,
        'is_consumer' => $roles['is_consumer'],
        'is_producer' => $roles['is_producer'],
        'usage_share_percent' => $roles['usage_share_percent'],
        'production_share_percent' => $roles['production_share_percent'],
        'usage_priority' => $roles['usage_priority'],
    ]);
    return true;
}

/** Names of Systems currently assigned to this Real Estate - the reason a delete would be blocked. */
function real_estate_delete_blockers(int $realEstateId, int $userId): array
{
    return array_map('system_display_label', get_real_estate_systems($realEstateId, $userId));
}

/**
 * Deletes a Real Estate. Unlike Contacts, this is blocked if any System is
 * still assigned to it - a System without a Real Estate would have nowhere
 * to source its address from, so the caller must reassign or delete those
 * Systems first.
 */
function delete_real_estate(int $realEstateId, int $userId): bool
{
    if (!get_owned_real_estate($realEstateId, $userId)) {
        return false;
    }
    if (!empty(real_estate_delete_blockers($realEstateId, $userId))) {
        return false;
    }
    $stmt = db()->prepare('DELETE FROM real_estate WHERE id = ?');
    $stmt->execute([$realEstateId]);
    return true;
}

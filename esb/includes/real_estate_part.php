<?php
/**
 * Real Estate Parts: named sub-areas of a Real Estate (roof face, carport,
 * ground mount), each with a maximum area and an efficiency percentage
 * relative to full south-facing performance. Ownership is always checked
 * by joining through real_estate (a Part has no user_id of its own) so a
 * user can never touch a Part on someone else's property.
 *
 * Not yet wired into panel-group assignment or the sizing engine - see the
 * scope note in migration 011.
 */

function get_owned_real_estate_part(int $partId, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT rep.* FROM real_estate_parts rep
         JOIN real_estate re ON re.id = rep.real_estate_id
         WHERE rep.id = ? AND re.user_id = ?'
    );
    $stmt->execute([$partId, $userId]);
    return $stmt->fetch() ?: null;
}

/** All Parts for one Real Estate, ownership-checked, oldest first (a stable, predictable order). */
function list_real_estate_parts(int $realEstateId, int $userId): array
{
    if (!get_owned_real_estate($realEstateId, $userId)) {
        return [];
    }
    return list_real_estate_parts_unchecked($realEstateId);
}

/**
 * Same as list_real_estate_parts() but skips the ownership check - only for
 * internal use by the sizing engine (recalculate_system()), which already
 * received $systemId from a caller that validated ownership itself. Never
 * call this directly from a page/controller with a user-supplied id.
 */
function list_real_estate_parts_unchecked(int $realEstateId): array
{
    $stmt = db()->prepare('SELECT * FROM real_estate_parts WHERE real_estate_id = ? ORDER BY id');
    $stmt->execute([$realEstateId]);
    return $stmt->fetchAll();
}

function create_real_estate_part(int $realEstateId, int $userId, array $details): ?int
{
    if (!get_owned_real_estate($realEstateId, $userId)) {
        return null;
    }
    $stmt = db()->prepare('INSERT INTO real_estate_parts
        (real_estate_id, name, max_area_sqft, efficiency_percent, notes)
        VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $realEstateId,
        $details['name'] ?? '',
        $details['max_area_sqft'] ?? 0,
        $details['efficiency_percent'] ?? 100,
        $details['notes'] ?? null,
    ]);
    return (int) db()->lastInsertId();
}

function update_real_estate_part(int $partId, int $userId, array $details): bool
{
    if (!get_owned_real_estate_part($partId, $userId)) {
        return false;
    }
    $stmt = db()->prepare('UPDATE real_estate_parts SET
        name = :name, max_area_sqft = :max_area_sqft, efficiency_percent = :efficiency_percent,
        notes = :notes, updated_at = CURRENT_TIMESTAMP
        WHERE id = :id');
    $stmt->execute([
        'id' => $partId,
        'name' => $details['name'] ?? '',
        'max_area_sqft' => $details['max_area_sqft'] ?? 0,
        'efficiency_percent' => $details['efficiency_percent'] ?? 100,
        'notes' => $details['notes'] ?? null,
    ]);
    return true;
}

/**
 * Deletes a Part. Always safe to delete outright - Parts have nothing
 * pointing at them yet (no panel-group assignment exists), so there's no
 * blocker check to make here the way there is for Real Estate/Systems.
 */
function delete_real_estate_part(int $partId, int $userId): bool
{
    if (!get_owned_real_estate_part($partId, $userId)) {
        return false;
    }
    $stmt = db()->prepare('DELETE FROM real_estate_parts WHERE id = ?');
    $stmt->execute([$partId]);
    return true;
}

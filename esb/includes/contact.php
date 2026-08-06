<?php
/**
 * Contacts: independent person identities (owners, decision-makers), no
 * longer tied to any single System's inline fields. A Contact is assigned
 * to a Real Estate (see real_estate.contact_id), and reaches Systems
 * transitively through whichever Real Estate they're built on. Available
 * to every account tier - unlike Payments, this isn't commercial-gated.
 */

/**
 * Loads a contact the current user owns, or null if it doesn't exist /
 * isn't theirs (never leaks existence of other users' contacts).
 */
function get_owned_contact(int $contactId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM contacts WHERE id = ? AND user_id = ?');
    $stmt->execute([$contactId, $userId]);
    return $stmt->fetch() ?: null;
}

/**
 * All of a user's contacts, alphabetical by last name then first name, with
 * an optional case-insensitive search across name/email/phone.
 */
function list_user_contacts(int $userId, string $search = ''): array
{
    $sql = 'SELECT * FROM contacts WHERE user_id = ?';
    $params = [$userId];

    $search = trim($search);
    if ($search !== '') {
        $sql .= ' AND (first_name LIKE ? OR middle_name LIKE ? OR last_name LIKE ?
                        OR email LIKE ? OR phone1 LIKE ? OR phone2 LIKE ?)';
        $needle = '%' . $search . '%';
        array_push($params, $needle, $needle, $needle, $needle, $needle, $needle);
    }

    $sql .= ' ORDER BY last_name, first_name';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** "First Last" (skips a blank middle name), or '' if the contact has no name on file. */
function contact_full_name(array $contact): string
{
    $parts = array_filter([
        $contact['first_name'],
        $contact['middle_name'],
        $contact['last_name'],
    ], fn($s) => trim((string) $s) !== '');
    return implode(' ', $parts);
}

/** The label used in dropdowns/cards: full name, or email as a fallback, or '(unnamed contact)'. */
function contact_display_label(array $contact): string
{
    $name = contact_full_name($contact);
    if ($name !== '') {
        return $name;
    }
    return trim($contact['email']) !== '' ? $contact['email'] : '(unnamed contact)';
}

function create_contact(int $userId, array $details): int
{
    $stmt = db()->prepare('INSERT INTO contacts
        (user_id, first_name, middle_name, last_name, phone1, phone2, email, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $userId,
        $details['first_name'] ?? '',
        $details['middle_name'] ?? '',
        $details['last_name'] ?? '',
        $details['phone1'] ?? '',
        $details['phone2'] ?? '',
        $details['email'] ?? '',
        $details['notes'] ?? null,
    ]);
    return (int) db()->lastInsertId();
}

function update_contact(int $contactId, int $userId, array $details): bool
{
    if (!get_owned_contact($contactId, $userId)) {
        return false;
    }
    $stmt = db()->prepare('UPDATE contacts SET
        first_name = :first_name, middle_name = :middle_name, last_name = :last_name,
        phone1 = :phone1, phone2 = :phone2, email = :email, notes = :notes,
        updated_at = CURRENT_TIMESTAMP
        WHERE id = :id');
    $stmt->execute([
        'id' => $contactId,
        'first_name' => $details['first_name'] ?? '',
        'middle_name' => $details['middle_name'] ?? '',
        'last_name' => $details['last_name'] ?? '',
        'phone1' => $details['phone1'] ?? '',
        'phone2' => $details['phone2'] ?? '',
        'email' => $details['email'] ?? '',
        'notes' => $details['notes'] ?? null,
    ]);
    return true;
}

/**
 * Deletes a contact. Any Real Estate assigned to it simply falls back to
 * no contact (real_estate.contact_id is ON DELETE SET NULL) - there's
 * nothing to block on, unlike deleting a Real Estate out from under a
 * System.
 */
function delete_contact(int $contactId, int $userId): bool
{
    if (!get_owned_contact($contactId, $userId)) {
        return false;
    }
    $stmt = db()->prepare('DELETE FROM contacts WHERE id = ?');
    $stmt->execute([$contactId]);
    return true;
}

/** Every System (owned by $userId) whose Real Estate is assigned to a given contact. */
function get_contact_systems(int $contactId, int $userId): array
{
    $stmt = db()->prepare(
        'SELECT s.* FROM systems s
         JOIN real_estate re ON re.id = s.real_estate_id
         WHERE re.contact_id = ? AND s.user_id = ?
         ORDER BY s.updated_at DESC'
    );
    $stmt->execute([$contactId, $userId]);
    return $stmt->fetchAll();
}

/** How many systems sit on a Real Estate assigned to each contact, keyed by contact id. */
function count_systems_per_contact(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT re.contact_id, COUNT(*) AS n FROM systems s
         JOIN real_estate re ON re.id = s.real_estate_id
         WHERE s.user_id = ? AND re.contact_id IS NOT NULL
         GROUP BY re.contact_id'
    );
    $stmt->execute([$userId]);
    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $counts[(int) $row['contact_id']] = (int) $row['n'];
    }
    return $counts;
}

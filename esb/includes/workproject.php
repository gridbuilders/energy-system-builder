<?php
/**
 * Projects: units of work ("verbs") performed on a System - e.g. "Initial
 * Install", "Q1 Maintenance Visit", "Battery Bank Expansion". A System can
 * have many Projects over its life. See includes/system.php for the
 * System (infrastructure noun) side of this.
 */

/** Loads a project the current user owns, or null. */
function get_owned_project(int $projectId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM projects WHERE id = ? AND user_id = ?');
    $stmt->execute([$projectId, $userId]);
    return $stmt->fetch() ?: null;
}

/**
 * Lists a user's projects, most-recently-updated first, with optional
 * filters: status, system_id, manager (substring match against name/email),
 * date_from/date_to (range over start_date). Every filter is optional and
 * they compose (AND'd together).
 */
function list_projects(int $userId, array $filters = []): array
{
    $where = ['p.user_id = ?'];
    $params = [$userId];

    if (!empty($filters['status'])) {
        $where[] = 'p.status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['system_id'])) {
        $where[] = 'p.system_id = ?';
        $params[] = (int) $filters['system_id'];
    }
    if (!empty($filters['manager'])) {
        $where[] = '(p.manager_name LIKE ? OR p.manager_email LIKE ?)';
        $needle = '%' . $filters['manager'] . '%';
        $params[] = $needle;
        $params[] = $needle;
    }
    if (!empty($filters['date_from'])) {
        $where[] = 'p.start_date >= ?';
        $params[] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = 'p.start_date <= ?';
        $params[] = $filters['date_to'];
    }

    $sql = 'SELECT p.*, s.name AS system_name, re.street_number, re.street_name, re.unit,
                   re.city, re.state, re.zip, re.country
            FROM projects p
            JOIN systems s ON s.id = p.system_id
            JOIN real_estate re ON re.id = s.real_estate_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY p.updated_at DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function create_project(int $userId, array $data): int
{
    $stmt = db()->prepare('INSERT INTO projects
        (user_id, system_id, name, start_date, expected_completion_date, end_date,
         manager_name, manager_email, manager_phone, status,
         payment_method, payment_status, total_amount, paid_amount, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $userId, $data['system_id'], $data['name'],
        $data['start_date'] ?: null, $data['expected_completion_date'] ?: null, $data['end_date'] ?: null,
        $data['manager_name'] ?? '', $data['manager_email'] ?? '', $data['manager_phone'] ?? '',
        $data['status'] ?? 'backlog',
        $data['payment_method'] ?? '', $data['payment_status'] ?? 'unpaid',
        $data['total_amount'] ?? 0, $data['paid_amount'] ?? 0,
        $data['notes'] ?? '',
    ]);
    return (int) db()->lastInsertId();
}

function update_project(int $projectId, int $userId, array $data): bool
{
    if (!get_owned_project($projectId, $userId)) {
        return false;
    }
    $stmt = db()->prepare('UPDATE projects SET
        system_id = :system_id, name = :name,
        start_date = :start_date, expected_completion_date = :expected_completion_date, end_date = :end_date,
        manager_name = :manager_name, manager_email = :manager_email, manager_phone = :manager_phone,
        status = :status,
        payment_method = :payment_method, payment_status = :payment_status,
        total_amount = :total_amount, paid_amount = :paid_amount,
        notes = :notes, updated_at = CURRENT_TIMESTAMP
        WHERE id = :id');
    $stmt->execute([
        'id' => $projectId,
        'system_id' => $data['system_id'],
        'name' => $data['name'],
        'start_date' => $data['start_date'] ?: null,
        'expected_completion_date' => $data['expected_completion_date'] ?: null,
        'end_date' => $data['end_date'] ?: null,
        'manager_name' => $data['manager_name'] ?? '',
        'manager_email' => $data['manager_email'] ?? '',
        'manager_phone' => $data['manager_phone'] ?? '',
        'status' => $data['status'] ?? 'backlog',
        'payment_method' => $data['payment_method'] ?? '',
        'payment_status' => $data['payment_status'] ?? 'unpaid',
        'total_amount' => $data['total_amount'] ?? 0,
        'paid_amount' => $data['paid_amount'] ?? 0,
        'notes' => $data['notes'] ?? '',
    ]);
    return true;
}

function delete_project(int $projectId, int $userId): bool
{
    if (!get_owned_project($projectId, $userId)) {
        return false;
    }
    $stmt = db()->prepare('DELETE FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    return true;
}

function project_status_label(string $status): string
{
    return match ($status) {
        'backlog' => 'Backlog',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        default => ucfirst($status),
    };
}

function project_status_badge_classes(string $status): string
{
    return match ($status) {
        'backlog' => 'bg-slate-100 text-slate-600',
        'in_progress' => 'bg-blue-50 text-blue-700',
        'completed' => 'bg-emerald-50 text-emerald-700',
        default => 'bg-slate-100 text-slate-600',
    };
}

/** How much of a project's total_amount is still outstanding. */
function project_balance_due(array $project): float
{
    return max(0.0, (float) $project['total_amount'] - (float) $project['paid_amount']);
}

// -----------------------------------------------------------------------
// Actions (a simple task checklist attached to a project)
// -----------------------------------------------------------------------

function list_project_actions(int $projectId): array
{
    $stmt = db()->prepare('SELECT * FROM project_actions WHERE project_id = ? ORDER BY sort_order, id');
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}

/** Replaces a project's entire action list. Rows: description, is_done. */
function save_project_actions(int $projectId, array $rows): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM project_actions WHERE project_id = ?');
    $del->execute([$projectId]);

    $stmt = $pdo->prepare('INSERT INTO project_actions (project_id, description, is_done, sort_order) VALUES (?, ?, ?, ?)');
    foreach (array_values($rows) as $i => $row) {
        $desc = trim($row['description'] ?? '');
        if ($desc === '') {
            continue;
        }
        $stmt->execute([$projectId, $desc, !empty($row['is_done']) ? 1 : 0, $i]);
    }
}

// -----------------------------------------------------------------------
// Materials (parts/hardware line items attached to a project)
// -----------------------------------------------------------------------

function list_project_materials(int $projectId): array
{
    $stmt = db()->prepare('SELECT * FROM project_materials WHERE project_id = ? ORDER BY sort_order, id');
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}

/** Replaces a project's entire material list. Rows: description, quantity, unit_cost_usd. */
function save_project_materials(int $projectId, array $rows): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM project_materials WHERE project_id = ?');
    $del->execute([$projectId]);

    $stmt = $pdo->prepare('INSERT INTO project_materials (project_id, description, quantity, unit_cost_usd, sort_order) VALUES (?, ?, ?, ?, ?)');
    foreach (array_values($rows) as $i => $row) {
        $desc = trim($row['description'] ?? '');
        if ($desc === '') {
            continue;
        }
        $stmt->execute([$projectId, $desc, (float) ($row['quantity'] ?? 1), (float) ($row['unit_cost_usd'] ?? 0), $i]);
    }
}

function project_materials_total(array $materials): float
{
    $total = 0.0;
    foreach ($materials as $m) {
        $total += (float) $m['quantity'] * (float) $m['unit_cost_usd'];
    }
    return $total;
}

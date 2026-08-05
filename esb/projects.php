<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if (delete_project($projectId, $user['id'])) {
            flash_set('success', 'Project deleted.');
        }
        redirect('projects.php');
    }
}

$systems = list_user_systems($user['id']);

$filters = [
    'status' => $_GET['status'] ?? '',
    'system_id' => $_GET['system_id'] ?? '',
    'manager' => trim($_GET['manager'] ?? ''),
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
];
$projects = list_projects($user['id'], $filters);

$pageTitle = 'Projects';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
  <p class="text-sm text-slate-500">Track work performed on your Systems - installs, expansions, maintenance visits.</p>
  <a href="<?= e(url('project_edit.php')) ?>"
     class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    + New Project
  </a>
</div>

<!-- Filters (sticky, matching the Presets page pattern) -->
<div class="sticky top-16 z-20 -mx-4 mb-4 bg-slate-50 px-4 pb-4 pt-1 sm:-mx-6 sm:px-6">
  <form method="get" class="curve grid grid-cols-1 gap-3 border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
    <div>
      <label class="lbl">Status</label>
      <select name="status" class="field" onchange="this.form.submit()">
        <option value="">All statuses</option>
        <option value="backlog" <?= $filters['status'] === 'backlog' ? 'selected' : '' ?>>Backlog</option>
        <option value="in_progress" <?= $filters['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
        <option value="completed" <?= $filters['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
      </select>
    </div>
    <div>
      <label class="lbl">System</label>
      <select name="system_id" class="field" onchange="this.form.submit()">
        <option value="">All systems</option>
        <?php foreach ($systems as $s): ?>
        <option value="<?= (int) $s['id'] ?>" <?= (string) $filters['system_id'] === (string) $s['id'] ? 'selected' : '' ?>>
          <?= e(system_display_label($s)) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="lbl">Manager (name or email)</label>
      <input type="text" name="manager" value="<?= e($filters['manager']) ?>" placeholder="Search manager..." class="field">
    </div>
    <div>
      <label class="lbl">Start date from</label>
      <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" class="field">
    </div>
    <div>
      <label class="lbl">Start date to</label>
      <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" class="field">
    </div>
    <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-5">
      <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Apply filters</button>
      <a href="<?= e(url('projects.php')) ?>" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Clear</a>
    </div>
  </form>
</div>

<?php if (empty($projects)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="text-slate-500">No projects match these filters.</p>
  </div>
<?php else: ?>
<div class="table-scroll overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50">
  <tr class="text-left text-xs font-medium text-slate-500">
    <th class="px-4 py-3">Project</th>
    <th class="px-4 py-3">System</th>
    <th class="px-4 py-3">Status</th>
    <th class="px-4 py-3">Manager</th>
    <th class="px-4 py-3">Start</th>
    <th class="px-4 py-3">Expected</th>
    <th class="px-4 py-3 text-right">Balance Due</th>
    <th class="px-4 py-3"></th>
  </tr>
</thead>
<tbody class="divide-y divide-slate-100">
  <?php foreach ($projects as $p):
      $systemLabel = system_address_line($p) !== '' ? system_address_line($p) : $p['system_name'];
      $balance = project_balance_due($p);
  ?>
  <tr class="hover:bg-slate-50">
    <td class="px-4 py-3 font-medium text-slate-900">
      <a href="<?= e(url('project_edit.php?project=' . $p['id'])) ?>" class="hover:underline"><?= e($p['name']) ?></a>
    </td>
    <td class="px-4 py-3 text-slate-600"><?= e($systemLabel) ?></td>
    <td class="px-4 py-3">
      <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium <?= project_status_badge_classes($p['status']) ?>">
        <?= e(project_status_label($p['status'])) ?>
      </span>
    </td>
    <td class="px-4 py-3 text-slate-600"><?= e($p['manager_name'] !== '' ? $p['manager_name'] : '-') ?></td>
    <td class="px-4 py-3 text-slate-600"><?= e($p['start_date'] ? date('M j, Y', strtotime($p['start_date'])) : '-') ?></td>
    <td class="px-4 py-3 text-slate-600"><?= e($p['expected_completion_date'] ? date('M j, Y', strtotime($p['expected_completion_date'])) : '-') ?></td>
    <td class="px-4 py-3 text-right <?= $balance > 0 ? 'font-medium text-amber-700' : 'text-slate-400' ?>"><?= money($balance) ?></td>
    <td class="px-4 py-3 text-right">
      <form method="post" onsubmit="return confirm('Delete this project? This cannot be undone.');" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="project_id" value="<?= (int) $p['id'] ?>">
        <button type="submit" class="text-slate-400 hover:text-red-600" aria-label="Delete project" title="Delete project">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
          </svg>
        </button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$commercial = is_commercial_account($user);

$projectId = (int) ($_GET['project'] ?? $_POST['project_id'] ?? 0);
$project = $projectId ? get_owned_project($projectId, $user['id']) : null;
if ($projectId && !$project) {
    flash_set('error', 'Project not found.');
    redirect('projects.php');
}

$systems = list_user_systems($user['id']);
if (empty($systems)) {
    flash_set('error', 'Create a System first - a Project always tracks work on a System.');
    redirect('systems.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $data = [
        'system_id' => (int) ($_POST['system_id'] ?? 0),
        'name' => trim($_POST['name'] ?? ''),
        'start_date' => $_POST['start_date'] ?? '',
        'expected_completion_date' => $_POST['expected_completion_date'] ?? '',
        'end_date' => $_POST['end_date'] ?? '',
        'manager_name' => trim($_POST['manager_name'] ?? ''),
        'manager_email' => trim($_POST['manager_email'] ?? ''),
        'manager_phone' => trim($_POST['manager_phone'] ?? ''),
        'status' => $_POST['status'] ?? 'backlog',
        'notes' => trim($_POST['notes'] ?? ''),
    ];

    if ($data['name'] === '') {
        $errors[] = 'Please give the project a name.';
    }
    if (!get_owned_system($data['system_id'], $user['id'])) {
        $errors[] = 'Please choose a valid System.';
    }
    if (!in_array($data['status'], ['backlog', 'in_progress', 'completed'], true)) {
        $errors[] = 'Please choose a valid status.';
    }
    foreach (['start_date', 'expected_completion_date', 'end_date'] as $d) {
        if ($data[$d] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data[$d])) {
            $errors[] = 'Please enter valid dates.';
            break;
        }
    }

    // Payment fields are commercial-tier only - a standard account's POST
    // can't touch them, so they simply keep whatever they already were
    // (all-zero/blank defaults for a brand-new project).
    if ($commercial) {
        $data['payment_method'] = $_POST['payment_method'] ?? '';
        $data['payment_status'] = $_POST['payment_status'] ?? 'unpaid';
        $data['total_amount'] = (float) ($_POST['total_amount'] ?? 0);
        $data['paid_amount'] = (float) ($_POST['paid_amount'] ?? 0);
        if (!in_array($data['payment_status'], ['unpaid', 'partial', 'paid'], true)) {
            $errors[] = 'Please choose a valid payment status.';
        }
        if ($data['paid_amount'] > $data['total_amount']) {
            $errors[] = 'Paid amount can\'t exceed the total amount.';
        }
    } elseif ($project) {
        $data['payment_method'] = $project['payment_method'];
        $data['payment_status'] = $project['payment_status'];
        $data['total_amount'] = (float) $project['total_amount'];
        $data['paid_amount'] = (float) $project['paid_amount'];
    }

    // Actions checklist (parallel POST arrays)
    $actionRows = [];
    $actionDescs = $_POST['action_description'] ?? [];
    $actionDones = $_POST['action_is_done'] ?? [];
    foreach ($actionDescs as $i => $desc) {
        if (trim($desc) === '') {
            continue;
        }
        $actionRows[] = ['description' => trim($desc), 'is_done' => !empty($actionDones[$i])];
    }

    // Materials list (parallel POST arrays)
    $materialRows = [];
    $matDescs = $_POST['material_description'] ?? [];
    $matQtys = $_POST['material_quantity'] ?? [];
    $matCosts = $_POST['material_unit_cost'] ?? [];
    foreach ($matDescs as $i => $desc) {
        if (trim($desc) === '') {
            continue;
        }
        $materialRows[] = [
            'description' => trim($desc),
            'quantity' => (float) ($matQtys[$i] ?? 1),
            'unit_cost_usd' => (float) ($matCosts[$i] ?? 0),
        ];
    }

    if (empty($errors)) {
        if ($project) {
            update_project($projectId, $user['id'], $data);
        } else {
            $projectId = create_project($user['id'], $data);
        }
        save_project_actions($projectId, $actionRows);
        save_project_materials($projectId, $materialRows);
        flash_set('success', $project ? 'Project updated.' : 'Project created.');
        redirect('projects.php');
    }
    // fall through to redisplay with errors - rebuild $project-shaped array from posted data
    $project = array_merge(['id' => $projectId], $data);
}

$displayActions = [];
$displayMaterials = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors)) {
    $displayActions = $actionRows;
    $displayMaterials = $materialRows;
} elseif ($project && $projectId) {
    $displayActions = array_map(fn($a) => ['description' => $a['description'], 'is_done' => (bool) $a['is_done']], list_project_actions($projectId));
    $displayMaterials = array_map(fn($m) => ['description' => $m['description'], 'quantity' => (float) $m['quantity'], 'unit_cost_usd' => (float) $m['unit_cost_usd']], list_project_materials($projectId));
}

$val = function (string $key, $default) use ($project) {
    return $project[$key] ?? $default;
};

$pageTitle = $project ? 'Edit Project' : 'New Project';
require __DIR__ . '/includes/layout_top.php';
?>

<a href="<?= e(url('projects.php')) ?>" class="mb-2 inline-block text-xs font-medium text-slate-400 hover:text-slate-600">&larr; All Projects</a>
<h1 class="mb-6 text-lg font-semibold text-slate-900"><?= $project ? 'Edit Project' : 'New Project' ?></h1>

<?php if (!empty($errors)): ?>
<div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
  <p class="font-medium">Please fix the following:</p>
  <ul class="mt-1 list-disc pl-5">
    <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<form method="post" class="space-y-6 pb-24" x-data="projectForm(<?= htmlspecialchars(json_encode($displayActions), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($displayMaterials), ENT_QUOTES) ?>)">
  <?= csrf_field() ?>
  <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">

  <!-- Basics -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Project Details</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2">
      <div class="sm:col-span-2">
        <label class="lbl">Project Name</label>
        <input type="text" name="name" required value="<?= e((string) $val('name', '')) ?>" placeholder="e.g. Initial Install" class="field">
      </div>
      <div class="sm:col-span-2">
        <label class="lbl">System</label>
        <select name="system_id" class="field">
          <?php foreach ($systems as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= (int) $val('system_id', $systems[0]['id']) === (int) $s['id'] ? 'selected' : '' ?>>
            <?= e(system_display_label($s)) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">Status</label>
        <select name="status" class="field">
          <?php foreach (['backlog' => 'Backlog', 'in_progress' => 'In Progress', 'completed' => 'Completed'] as $v => $l): ?>
          <option value="<?= $v ?>" <?= $val('status', 'backlog') === $v ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div></div>
      <div>
        <label class="lbl">Start Date</label>
        <input type="date" name="start_date" value="<?= e((string) $val('start_date', '')) ?>" class="field">
      </div>
      <div>
        <label class="lbl">Expected Completion</label>
        <input type="date" name="expected_completion_date" value="<?= e((string) $val('expected_completion_date', '')) ?>" class="field">
      </div>
      <div>
        <label class="lbl">End Date</label>
        <input type="date" name="end_date" value="<?= e((string) $val('end_date', '')) ?>" class="field">
      </div>
      <div></div>
      <div class="sm:col-span-2">
        <label class="lbl">Notes</label>
        <textarea name="notes" rows="3" class="field"><?= e((string) $val('notes', '')) ?></textarea>
      </div>
    </div>
  </section>

  <!-- Project Manager -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Project Manager</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-3">
      <input type="text" name="manager_name" value="<?= e((string) $val('manager_name', '')) ?>" placeholder="Name" class="field">
      <input type="email" name="manager_email" value="<?= e((string) $val('manager_email', '')) ?>" placeholder="Email" class="field">
      <input type="text" name="manager_phone" value="<?= e((string) $val('manager_phone', '')) ?>" placeholder="Phone" class="field">
    </div>
  </section>

  <!-- Actions checklist -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Actions</h2>
    <div class="p-5">
      <template x-for="(row, i) in actions" :key="i">
        <div class="mb-2 flex items-center gap-2">
          <input type="checkbox" :name="'action_is_done[' + i + ']'" value="1" x-model="row.is_done" class="h-4 w-4 rounded border-slate-300">
          <input type="text" :name="'action_description[' + i + ']'" x-model="row.description" placeholder="e.g. Mount panels" class="field flex-1">
          <button type="button" @click="actions.splice(i, 1)" class="text-slate-400 hover:text-red-600" aria-label="Remove action">&times;</button>
        </div>
      </template>
      <button type="button" @click="actions.push({description: '', is_done: false})"
              class="mt-1 inline-flex items-center gap-1 text-sm font-medium text-blue-600 hover:text-blue-700">
        + Add action
      </button>
    </div>
  </section>

  <!-- Materials -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Materials</h2>
    <div class="p-5">
      <template x-for="(row, i) in materials" :key="i">
        <div class="mb-2 grid grid-cols-12 items-center gap-2">
          <input type="text" :name="'material_description[' + i + ']'" x-model="row.description" placeholder="e.g. MC4 connectors" class="field col-span-6">
          <input type="number" step="0.01" min="0" :name="'material_quantity[' + i + ']'" x-model.number="row.quantity" placeholder="Qty" class="field col-span-2">
          <input type="number" step="0.01" min="0" :name="'material_unit_cost[' + i + ']'" x-model.number="row.unit_cost_usd" placeholder="Unit cost" class="field col-span-3">
          <button type="button" @click="materials.splice(i, 1)" class="col-span-1 text-slate-400 hover:text-red-600" aria-label="Remove material">&times;</button>
        </div>
      </template>
      <button type="button" @click="materials.push({description: '', quantity: 1, unit_cost_usd: 0})"
              class="mt-1 inline-flex items-center gap-1 text-sm font-medium text-blue-600 hover:text-blue-700">
        + Add material
      </button>
      <p class="mt-3 text-sm text-slate-500">
        Materials subtotal: <strong x-text="'$' + materialsTotal().toFixed(2)"></strong>
      </p>
    </div>
  </section>

  <?php if ($commercial): ?>
  <!-- Payment (commercial tier) -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Payment</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2">
      <div>
        <label class="lbl">Payment Method</label>
        <select name="payment_method" class="field">
          <?php foreach (['' => '(not set)', 'cash' => 'Cash', 'check' => 'Check', 'paypal' => 'PayPal', 'other' => 'Other'] as $v => $l): ?>
          <option value="<?= e($v) ?>" <?= $val('payment_method', '') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">Payment Status</label>
        <select name="payment_status" class="field">
          <?php foreach (['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid'] as $v => $l): ?>
          <option value="<?= $v ?>" <?= $val('payment_status', 'unpaid') === $v ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">Total Amount ($)</label>
        <input type="number" step="0.01" min="0" name="total_amount" value="<?= e((string) $val('total_amount', 0)) ?>" class="field">
      </div>
      <div>
        <label class="lbl">Paid Amount ($)</label>
        <input type="number" step="0.01" min="0" name="paid_amount" value="<?= e((string) $val('paid_amount', 0)) ?>" class="field">
      </div>
    </div>
    <?php if ($project && (float) $val('total_amount', 0) > 0): ?>
    <div class="border-t border-slate-100 p-5">
      <a href="<?= e(url('project_payment.php?project=' . $projectId)) ?>"
         class="inline-flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-medium text-blue-700 hover:bg-blue-100">
        Open customer-facing payment screen &rarr;
      </a>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <div class="flex gap-2">
    <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
      <?= $project ? 'Save Project' : 'Create Project' ?>
    </button>
    <a href="<?= e(url('projects.php')) ?>" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
  </div>
</form>

<script>
  function projectForm(initialActions, initialMaterials) {
    return {
      actions: initialActions || [],
      materials: initialMaterials || [],
      materialsTotal() {
        return this.materials.reduce((sum, m) => sum + (parseFloat(m.quantity) || 0) * (parseFloat(m.unit_cost_usd) || 0), 0);
      },
    };
  }
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash_set('error', 'Please give the microgrid a name.');
        } else {
            $newId = create_microgrid($user['id'], $name);
            flash_set('success', 'Microgrid created - now assign some systems to it.');
            redirect('microgrid_edit.php?microgrid=' . $newId);
        }
    } elseif ($action === 'delete') {
        $microgridId = (int) ($_POST['microgrid_id'] ?? 0);
        $microgrid = get_owned_microgrid($microgridId, $user['id']);
        if ($microgrid) {
            $stmt = db()->prepare('DELETE FROM microgrids WHERE id = ?');
            $stmt->execute([$microgridId]);
            flash_set('success', 'Microgrid deleted. Its member systems were not affected.');
        }
    } elseif ($action === 'rename') {
        $microgridId = (int) ($_POST['microgrid_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $microgrid = get_owned_microgrid($microgridId, $user['id']);
        if ($microgrid && $name !== '') {
            $stmt = db()->prepare('UPDATE microgrids SET name = ? WHERE id = ?');
            $stmt->execute([$name, $microgridId]);
            flash_set('success', 'Microgrid renamed.');
        }
    }
    redirect('microgrids.php');
}

$microgrids = list_user_microgrids($user['id']);

$pageTitle = 'Microgrids';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
  <p class="text-sm text-slate-500">
    A microgrid is a named rollup of your existing systems - a portfolio total, not a shared physical power
    system. Each member system keeps its own hardware and its own Dashboard; a microgrid just sums them.
  </p>
  <button type="button" onclick="document.getElementById('create-modal').classList.remove('hidden')"
          class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    + New Microgrid
  </button>
</div>

<?php if (empty($microgrids)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="text-slate-500">You don't have any microgrids yet. Create one, then assign a few systems to it.</p>
  </div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
  <?php foreach ($microgrids as $mg): ?>
  <div class="curve border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-2">
      <h3 class="font-semibold text-slate-900"><?= e($mg['name']) ?></h3>
      <form method="post" onsubmit="return confirm('Delete this microgrid? Member systems and their hardware are not affected.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="microgrid_id" value="<?= (int) $mg['id'] ?>">
        <button type="submit" class="text-slate-400 hover:text-red-600" aria-label="Delete microgrid" title="Delete microgrid">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
          </svg>
        </button>
      </form>
    </div>
    <p class="mt-2 text-sm text-slate-500"><?= (int) $mg['member_count'] ?> system<?= (int) $mg['member_count'] === 1 ? '' : 's' ?></p>
    <p class="mt-3 text-xs text-slate-400">Updated <?= e(date('M j, Y', strtotime($mg['updated_at']))) ?></p>
    <div class="mt-4 flex gap-2">
      <a href="<?= e(url('microgrid_dashboard.php?microgrid=' . $mg['id'])) ?>"
         class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-center text-sm font-medium text-slate-700 hover:bg-slate-50">View</a>
      <a href="<?= e(url('microgrid_edit.php?microgrid=' . $mg['id'])) ?>"
         class="flex-1 rounded-lg bg-blue-600 px-3 py-2 text-center text-sm font-medium text-white hover:bg-blue-700">Manage Systems</a>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Create microgrid modal -->
<div id="create-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
  <div class="w-full max-w-sm rounded-xl bg-white p-6 shadow-lg">
    <h3 class="mb-4 text-lg font-semibold text-slate-900">New Microgrid</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label class="mb-1 block text-sm font-medium text-slate-700" for="name">Microgrid name</label>
      <input type="text" id="name" name="name" required autofocus placeholder="e.g. West Ridge Community"
             class="mb-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
      <div class="flex gap-2">
        <button type="button" onclick="document.getElementById('create-modal').classList.add('hidden')"
                class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" class="flex-1 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Create</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

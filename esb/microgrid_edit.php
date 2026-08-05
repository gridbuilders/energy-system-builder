<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$microgridId = (int) ($_GET['microgrid'] ?? $_POST['microgrid_id'] ?? 0);
$microgrid = get_owned_microgrid($microgridId, $user['id']);

if (!$microgrid) {
    flash_set('error', 'Microgrid not found.');
    redirect('microgrids.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $buyPrice = (float) ($_POST['buy_price_per_kwh'] ?? 0.15);
    $sellPrice = (float) ($_POST['sell_price_per_kwh'] ?? 0.10);
    if ($buyPrice < 0 || $sellPrice < 0) {
        $errors[] = 'Electricity prices cannot be negative.';
    }

    if (empty($errors)) {
        $stmt = db()->prepare('UPDATE microgrids SET buy_price_per_kwh = ?, sell_price_per_kwh = ? WHERE id = ?');
        $stmt->execute([$buyPrice, $sellPrice, $microgridId]);

        $selectedIds = array_map('intval', $_POST['system_ids'] ?? []);
        save_microgrid_members($microgridId, $user['id'], $selectedIds);
        flash_set('success', 'Microgrid updated.');
        redirect('microgrid_dashboard.php?microgrid=' . $microgridId);
    }
}

$allSystems = list_user_systems($user['id']);
$memberIds = get_microgrid_member_ids($microgridId);
$selBuyPrice = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['buy_price_per_kwh'] ?? 0.15) : $microgrid['buy_price_per_kwh'];
$selSellPrice = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['sell_price_per_kwh'] ?? 0.10) : $microgrid['sell_price_per_kwh'];

$pageTitle = 'Manage · ' . $microgrid['name'];
require __DIR__ . '/includes/layout_top.php';
?>

<?php if (!empty($errors)): ?>
<div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
  <ul class="list-disc pl-5">
    <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<?php if (empty($allSystems)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="mb-4 text-slate-500">You don't have any systems yet - create one first.</p>
    <a href="<?= e(url('systems.php')) ?>" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Go to Systems</a>
  </div>
<?php else: ?>
<form method="post" class="space-y-6 pb-24">
  <?= csrf_field() ?>
  <input type="hidden" name="microgrid_id" value="<?= (int) $microgridId ?>">

  <!-- Electricity pricing -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Electricity Pricing</h2>
    <div class="p-5">
      <p class="mb-4 text-sm text-slate-500">
        Applies to every member system below - a microgrid prices consistently so buying/selling stays uniform
        across all its sites. Individual member systems can't set their own rate while they're in this microgrid.
      </p>
      <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">Buy Price (grid import, $/kWh)</label>
          <input type="number" name="buy_price_per_kwh" step="0.0001" min="0" value="<?= e((string) $selBuyPrice) ?>" class="field">
        </div>
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">Sell Price (grid export, $/kWh)</label>
          <input type="number" name="sell_price_per_kwh" step="0.0001" min="0" value="<?= e((string) $selSellPrice) ?>" class="field">
        </div>
      </div>
    </div>
  </section>

  <!-- Membership -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Member Systems</h2>
    <p class="px-5 pt-4 text-sm text-slate-500">
      Check every system that belongs to <strong><?= e($microgrid['name']) ?></strong>. Systems stay exactly as
      they are - this only changes what's included in this microgrid's combined totals.
    </p>
    <div class="mt-4 divide-y divide-slate-100 border-t border-slate-100">
      <?php foreach ($allSystems as $p): $calc = get_calculations($p['id']); $checked = in_array((int) $p['id'], $memberIds, true); ?>
      <label class="flex cursor-pointer items-center justify-between gap-4 p-4 hover:bg-slate-50">
        <div class="flex items-center gap-3">
          <input type="checkbox" name="system_ids[]" value="<?= (int) $p['id'] ?>" <?= $checked ? 'checked' : '' ?>
                 class="h-5 w-5 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
          <div>
            <p class="font-medium text-slate-900"><?= e(system_display_label($p)) ?></p>
            <?php if ($calc): ?>
            <p class="text-xs text-slate-400">
              <?= (int) $calc['panel_count'] ?> panels · <?= (int) $calc['batteries_total'] ?> batteries · <?= money((float) $calc['cost_total']) ?>
            </p>
            <?php else: ?>
            <p class="text-xs text-slate-400">Not configured yet</p>
            <?php endif; ?>
          </div>
        </div>
      </label>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="sticky bottom-4 flex justify-end gap-3 rounded-xl border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
    <a href="<?= e(url('microgrids.php')) ?>" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
    <button type="submit" class="rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Save Microgrid</button>
  </div>
</form>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

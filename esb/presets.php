<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$type = $_GET['type'] ?? 'panel';
$validTypes = ['panel', 'mppt', 'battery', 'wind', 'generator', 'location'];
if (!in_array($type, $validTypes, true)) {
    $type = 'panel';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $postType = $_POST['type'] ?? 'panel';
    if (!in_array($postType, $validTypes, true)) {
        $postType = 'panel';
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $table = $postType . '_db';
        // Only allow deleting rows the user created themselves - global presets are protected.
        $stmt = db()->prepare("DELETE FROM {$table} WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user['id']]);
        flash_set('success', 'Custom entry removed.');
    } elseif ($action === 'create') {
        try {
            if ($postType === 'panel') {
                $stmt = db()->prepare('INSERT INTO panel_db (user_id, brand, model, watts, vmp, imp, voc, isc, length_in, width_in, price_usd)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], trim($_POST['brand']), trim($_POST['model']),
                    (float) $_POST['watts'], (float) $_POST['vmp'], (float) $_POST['imp'], (float) $_POST['voc'], (float) $_POST['isc'],
                    (float) $_POST['length_in'], (float) $_POST['width_in'], (float) ($_POST['price_usd'] ?: 0)]);
            } elseif ($postType === 'mppt') {
                $stmt = db()->prepare('INSERT INTO mppt_db (user_id, brand, model, compatible_voltages, max_charge_current, max_pv_voc, max_pv_power_12v, max_pv_power_24v, max_pv_power_48v, price_usd, notes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], trim($_POST['brand']), trim($_POST['model']), trim($_POST['compatible_voltages']),
                    (float) $_POST['max_charge_current'], $_POST['max_pv_voc'] !== '' ? (float) $_POST['max_pv_voc'] : null,
                    $_POST['max_pv_power_12v'] !== '' ? (float) $_POST['max_pv_power_12v'] : null,
                    $_POST['max_pv_power_24v'] !== '' ? (float) $_POST['max_pv_power_24v'] : null,
                    $_POST['max_pv_power_48v'] !== '' ? (float) $_POST['max_pv_power_48v'] : null,
                    (float) ($_POST['price_usd'] ?: 0), trim($_POST['notes'] ?? '')]);
            } elseif ($postType === 'battery') {
                $stmt = db()->prepare('INSERT INTO battery_db (user_id, brand, model, nominal_voltage, capacity_ah, recommended_dod, chemistry, max_parallel_units, price_usd, notes)
                    VALUES (?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], trim($_POST['brand']), trim($_POST['model']),
                    (float) $_POST['nominal_voltage'], (float) $_POST['capacity_ah'], ((float) $_POST['recommended_dod_pct']) / 100.0,
                    trim($_POST['chemistry']), $_POST['max_parallel_units'] !== '' ? (int) $_POST['max_parallel_units'] : null,
                    (float) ($_POST['price_usd'] ?: 0), trim($_POST['notes'] ?? '')]);
            } elseif ($postType === 'wind') {
                $stmt = db()->prepare('INSERT INTO wind_db (user_id, brand, model, rated_watts, capacity_factor, price_usd, notes)
                    VALUES (?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], trim($_POST['brand']), trim($_POST['model']),
                    (float) $_POST['rated_watts'], ((float) $_POST['capacity_factor_pct']) / 100.0,
                    (float) ($_POST['price_usd'] ?: 0), trim($_POST['notes'] ?? '')]);
            } elseif ($postType === 'generator') {
                $stmt = db()->prepare('INSERT INTO generator_db (user_id, brand, model, rated_watts, surge_watts, fuel_type, fuel_burn_gph, price_usd, notes)
                    VALUES (?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], trim($_POST['brand']), trim($_POST['model']),
                    (float) $_POST['rated_watts'], $_POST['surge_watts'] !== '' ? (float) $_POST['surge_watts'] : null,
                    trim($_POST['fuel_type']), $_POST['fuel_burn_gph'] !== '' ? (float) $_POST['fuel_burn_gph'] : null,
                    (float) ($_POST['price_usd'] ?: 0), trim($_POST['notes'] ?? '')]);
            } elseif ($postType === 'location') {
                $country = trim($_POST['country'] ?? '');
                $state = trim($_POST['state'] ?? '');
                $city = trim($_POST['city'] ?? '');
                $name = trim($country . ', ' . $state . ', ' . $city, ', ');
                $stmt = db()->prepare('INSERT INTO location_db (user_id, country, state, city, name, psh_jan,psh_feb,psh_mar,psh_apr,psh_may,psh_jun,psh_jul,psh_aug,psh_sep,psh_oct,psh_nov,psh_dec)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $months = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
                $vals = array_map(fn($m) => (float) ($_POST['psh_' . $m] ?? 0), $months);
                $stmt->execute(array_merge([$user['id'], $country, $state, $city, $name], $vals));
            }
            flash_set('success', 'Custom entry added.');
        } catch (Exception $ex) {
            flash_set('error', 'Could not save that entry - please check the values and try again.');
        }
    }
    redirect('presets.php?type=' . $postType);
}

$allRows = $type === 'location' ? list_locations($user['id']) : list_presets($type . '_db', $user['id']);
$totalRows = count($allRows);

// Pagination (Prompt 1, item 3): PRESETS_PER_PAGE is set in config.php.
$totalPages = max(1, (int) ceil($totalRows / PRESETS_PER_PAGE));
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * PRESETS_PER_PAGE;
$rows = array_slice($allRows, $offset, PRESETS_PER_PAGE);

$pageTitle = 'Presets';
require __DIR__ . '/includes/layout_top.php';

$tabs = ['panel' => 'Solar Panels', 'mppt' => 'Charge Controllers', 'battery' => 'Batteries', 'wind' => 'Wind Turbines', 'generator' => 'Backup Generators', 'location' => 'Locations'];
?>

<p class="mb-4 text-sm text-slate-500">Global presets (gray badge) are shared with every user. Your custom entries (blue badge) are only visible to you and can be deleted.</p>

<!-- Sticky filter area: tabs + search/add bar stay pinned below the topbar
     while the results table below scrolls underneath them. -->
<div class="sticky top-16 z-20 -mx-4 bg-slate-50 px-4 pb-4 pt-1 sm:-mx-6 sm:px-6">
  <div class="flex gap-1 overflow-x-auto rounded-lg border-b border-slate-200 p-1">
    <?php foreach ($tabs as $key => $label): ?>
    <a href="<?= e(url('presets.php?type=' . $key)) ?>"
       class="whitespace-nowrap rounded-md px-4 py-2 text-sm font-medium <?= $type === $key ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' ?>">
      <?= e($label) ?>
    </a>
    <?php endforeach; ?>
  </div>

  <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="relative sm:w-72">
      <input type="text" id="preset-search" placeholder="Search <?= e(strtolower($tabs[$type])) ?>..."
             oninput="filterPresetTable(this.value)"
             class="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
      <svg xmlns="http://www.w3.org/2000/svg" class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
      </svg>
    </div>
    <button type="button" onclick="document.getElementById('add-modal').classList.remove('hidden')"
            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
      + Add Custom <?= e(rtrim($tabs[$type], 's')) ?>
    </button>
  </div>
  <p class="mt-2 text-xs text-slate-400">
    Search only filters the entries shown on this page - use the page controls below the table to reach the rest.
  </p>
</div>

<p id="preset-count" class="mb-2 mt-4 text-xs text-slate-400">
  Showing <?= $totalRows === 0 ? 0 : $offset + 1 ?>-<?= min($offset + PRESETS_PER_PAGE, $totalRows) ?> of <?= $totalRows ?> entries
</p>

<div class="table-scroll overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50">
<tr>
  <th class="px-4 py-3 text-left font-medium text-slate-500"></th>
  <?php if ($type === 'panel'): ?>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Brand / Model</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Watts</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Vmp</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Isc</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Area (sqft)</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Price</th>
  <?php elseif ($type === 'mppt'): ?>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Brand / Model</th>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Voltages</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Max A</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Max PV @48V</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Price</th>
  <?php elseif ($type === 'battery'): ?>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Brand / Model</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">V</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Ah</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Chemistry</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Max Parallel</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Price</th>
  <?php elseif ($type === 'wind'): ?>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Brand / Model</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Rated Watts</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Capacity Factor</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Price</th>
  <?php elseif ($type === 'generator'): ?>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Brand / Model</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Rated W</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Surge W</th>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Fuel</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Price</th>
  <?php else: ?>
    <th class="px-4 py-3 text-left font-medium text-slate-500">Country</th>
    <th class="px-4 py-3 text-left font-medium text-slate-500">State</th>
    <th class="px-4 py-3 text-left font-medium text-slate-500">City</th>
    <th class="px-4 py-3 text-right font-medium text-slate-500">Annual Avg PSH</th>
  <?php endif; ?>
  <th class="px-4 py-3"></th>
</tr>
</thead>
<tbody class="divide-y divide-slate-100">
<?php foreach ($rows as $r): $isCustom = $r['user_id'] !== null;
  $searchText = strtolower(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '') . ' ' . ($r['name'] ?? '') . ' ' . ($r['country'] ?? '') . ' ' . ($r['state'] ?? '') . ' ' . ($r['city'] ?? '')); ?>
<tr class="<?= $isCustom ? 'bg-blue-50/40' : '' ?>" data-search="<?= e($searchText) ?>">
  <td class="px-4 py-3">
    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium <?= $isCustom ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600' ?>">
      <?= $isCustom ? 'Custom' : 'Global' ?>
    </span>
  </td>
  <?php if ($type === 'panel'): ?>
    <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['watts'], 0) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['vmp'], 1) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['isc'], 2) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['area_sqft'], 2) ?></td>
    <td class="px-4 py-3 text-right"><?= money((float) $r['price_usd']) ?></td>
  <?php elseif ($type === 'mppt'): ?>
    <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td class="px-4 py-3"><?= e($r['compatible_voltages']) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['max_charge_current'], 0) ?></td>
    <td class="px-4 py-3 text-right"><?= $r['max_pv_power_48v'] !== null ? fnum($r['max_pv_power_48v'], 0) : '-' ?></td>
    <td class="px-4 py-3 text-right"><?= money((float) $r['price_usd']) ?></td>
  <?php elseif ($type === 'battery'): ?>
    <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['nominal_voltage'], 1) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['capacity_ah'], 0) ?></td>
    <td class="px-4 py-3 text-right"><?= e($r['chemistry']) ?></td>
    <td class="px-4 py-3 text-right"><?= $r['max_parallel_units'] !== null ? (int) $r['max_parallel_units'] : '-' ?></td>
    <td class="px-4 py-3 text-right"><?= money((float) $r['price_usd']) ?></td>
  <?php elseif ($type === 'wind'): ?>
    <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['rated_watts'], 0) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum(((float) $r['capacity_factor']) * 100, 0) ?>%</td>
    <td class="px-4 py-3 text-right"><?= money((float) $r['price_usd']) ?></td>
  <?php elseif ($type === 'generator'): ?>
    <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum($r['rated_watts'], 0) ?></td>
    <td class="px-4 py-3 text-right"><?= $r['surge_watts'] !== null ? fnum($r['surge_watts'], 0) : '-' ?></td>
    <td class="px-4 py-3"><?= e($r['fuel_type']) ?></td>
    <td class="px-4 py-3 text-right"><?= money((float) $r['price_usd']) ?></td>
  <?php else: ?>
    <td class="px-4 py-3"><?= e($r['country'] !== '' ? $r['country'] : '-') ?></td>
    <td class="px-4 py-3"><?= e($r['state'] !== '' ? $r['state'] : '-') ?></td>
    <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['city'] !== '' ? $r['city'] : $r['name']) ?></td>
    <td class="px-4 py-3 text-right"><?= fnum(location_annual_avg_psh($r), 2) ?></td>
  <?php endif; ?>
  <td class="px-4 py-3 text-right">
    <?php if ($isCustom): ?>
    <form method="post" onsubmit="return confirm('Delete this custom entry?');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="type" value="<?= e($type) ?>">
      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
      <button type="submit" class="text-slate-400 hover:text-red-600">Delete</button>
    </form>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<!-- Pagination controls -->
<?php if ($totalPages > 1): ?>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
  <p class="text-xs text-slate-400">Page <?= $page ?> of <?= $totalPages ?></p>
  <div class="flex items-center gap-1">
    <?php
      $pageUrl = fn(int $p) => e(url('presets.php?type=' . $type . '&page=' . $p));
      $windowStart = max(1, $page - 2);
      $windowEnd = min($totalPages, $page + 2);
    ?>
    <a href="<?= $pageUrl(max(1, $page - 1)) ?>"
       class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium <?= $page <= 1 ? 'pointer-events-none text-slate-300' : 'text-slate-600 hover:bg-slate-50' ?>">Prev</a>
    <?php if ($windowStart > 1): ?>
      <a href="<?= $pageUrl(1) ?>" class="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-50">1</a>
      <?php if ($windowStart > 2): ?><span class="px-1 text-slate-400">&hellip;</span><?php endif; ?>
    <?php endif; ?>
    <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
      <a href="<?= $pageUrl($p) ?>"
         class="rounded-lg px-3 py-1.5 text-sm font-medium <?= $p === $page ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-50' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($windowEnd < $totalPages): ?>
      <?php if ($windowEnd < $totalPages - 1): ?><span class="px-1 text-slate-400">&hellip;</span><?php endif; ?>
      <a href="<?= $pageUrl($totalPages) ?>" class="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-50"><?= $totalPages ?></a>
    <?php endif; ?>
    <a href="<?= $pageUrl(min($totalPages, $page + 1)) ?>"
       class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium <?= $page >= $totalPages ? 'pointer-events-none text-slate-300' : 'text-slate-600 hover:bg-slate-50' ?>">Next</a>
  </div>
</div>
<?php endif; ?>

<!-- Add modal -->
<div id="add-modal" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-900/50 p-4">
  <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-lg my-8">
    <h3 class="mb-4 text-lg font-semibold text-slate-900">Add Custom <?= e(rtrim($tabs[$type], 's')) ?></h3>
    <form method="post" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="type" value="<?= e($type) ?>">

      <?php if ($type === 'location'): ?>
        <div class="grid grid-cols-3 gap-2">
          <div><label class="lbl">Country</label><input type="text" name="country" required value="United States" class="field"></div>
          <div><label class="lbl">State</label><input type="text" name="state" required class="field"></div>
          <div><label class="lbl">City</label><input type="text" name="city" required class="field"></div>
        </div>
        <div class="grid grid-cols-3 gap-2">
          <?php foreach (['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'] as $m): ?>
          <div><label class="lbl text-xs"><?= ucfirst($m) ?> PSH</label><input type="number" step="0.1" name="psh_<?= $m ?>" required class="field"></div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="lbl">Brand</label><input type="text" name="brand" required class="field"></div>
          <div><label class="lbl">Model</label><input type="text" name="model" required class="field"></div>
        </div>
      <?php endif; ?>

      <?php if ($type === 'panel'): ?>
        <div class="grid grid-cols-3 gap-3">
          <div><label class="lbl">Watts</label><input type="number" step="0.1" name="watts" required class="field"></div>
          <div><label class="lbl">Vmp (V)</label><input type="number" step="0.1" name="vmp" required class="field"></div>
          <div><label class="lbl">Imp (A)</label><input type="number" step="0.1" name="imp" required class="field"></div>
          <div><label class="lbl">Voc (V)</label><input type="number" step="0.1" name="voc" required class="field"></div>
          <div><label class="lbl">Isc (A)</label><input type="number" step="0.1" name="isc" required class="field"></div>
          <div><label class="lbl">Price ($)</label><input type="number" step="0.01" name="price_usd" class="field"></div>
          <div><label class="lbl">Length (in)</label><input type="number" step="0.1" name="length_in" required class="field"></div>
          <div><label class="lbl">Width (in)</label><input type="number" step="0.1" name="width_in" required class="field"></div>
        </div>
      <?php elseif ($type === 'mppt'): ?>
        <div class="grid grid-cols-2 gap-3">
          <div class="col-span-2"><label class="lbl">Compatible Voltages</label><input type="text" name="compatible_voltages" placeholder="e.g. 12/24/48V" required class="field"></div>
          <div><label class="lbl">Max Charge Current (A)</label><input type="number" step="0.1" name="max_charge_current" required class="field"></div>
          <div><label class="lbl">Max PV Voc (V)</label><input type="number" step="0.1" name="max_pv_voc" class="field"></div>
          <div><label class="lbl">Max PV Power @12V (W)</label><input type="number" step="1" name="max_pv_power_12v" class="field"></div>
          <div><label class="lbl">Max PV Power @24V (W)</label><input type="number" step="1" name="max_pv_power_24v" class="field"></div>
          <div><label class="lbl">Max PV Power @48V (W)</label><input type="number" step="1" name="max_pv_power_48v" class="field"></div>
          <div><label class="lbl">Price ($)</label><input type="number" step="0.01" name="price_usd" class="field"></div>
          <div class="col-span-2"><label class="lbl">Notes</label><textarea name="notes" rows="2" class="field"></textarea></div>
        </div>
      <?php elseif ($type === 'battery'): ?>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="lbl">Nominal Voltage (V)</label><input type="number" step="0.1" name="nominal_voltage" required class="field"></div>
          <div><label class="lbl">Capacity (Ah)</label><input type="number" step="1" name="capacity_ah" required class="field"></div>
          <div><label class="lbl">Recommended DoD (%)</label><input type="number" step="1" name="recommended_dod_pct" value="80" required class="field"></div>
          <div><label class="lbl">Chemistry</label><input type="text" name="chemistry" placeholder="LiFePO4" required class="field"></div>
          <div><label class="lbl">Max Parallel Units</label><input type="number" step="1" name="max_parallel_units" class="field"></div>
          <div><label class="lbl">Price ($)</label><input type="number" step="0.01" name="price_usd" class="field"></div>
          <div class="col-span-2"><label class="lbl">Notes</label><textarea name="notes" rows="2" class="field"></textarea></div>
        </div>
      <?php elseif ($type === 'wind'): ?>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="lbl">Rated Watts</label><input type="number" step="1" name="rated_watts" required class="field"></div>
          <div><label class="lbl">Assumed Capacity Factor (%)</label><input type="number" step="1" name="capacity_factor_pct" value="25" required class="field"></div>
          <div><label class="lbl">Price ($)</label><input type="number" step="0.01" name="price_usd" class="field"></div>
          <div class="col-span-2"><label class="lbl">Notes</label><textarea name="notes" rows="2" placeholder="Cut-in speed, rated wind speed, site notes..." class="field"></textarea></div>
        </div>
      <?php elseif ($type === 'generator'): ?>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="lbl">Rated Watts (continuous)</label><input type="number" step="1" name="rated_watts" required class="field"></div>
          <div><label class="lbl">Surge Watts</label><input type="number" step="1" name="surge_watts" class="field"></div>
          <div><label class="lbl">Fuel Type</label><input type="text" name="fuel_type" placeholder="Gasoline / Propane / Diesel / Natural Gas" required class="field"></div>
          <div><label class="lbl">Fuel Burn Rate (gal/hr)</label><input type="number" step="0.01" name="fuel_burn_gph" class="field"></div>
          <div><label class="lbl">Price ($)</label><input type="number" step="0.01" name="price_usd" class="field"></div>
          <div class="col-span-2"><label class="lbl">Notes</label><textarea name="notes" rows="2" class="field"></textarea></div>
        </div>
      <?php endif; ?>

      <div class="flex gap-2 pt-2">
        <button type="button" onclick="document.getElementById('add-modal').classList.add('hidden')"
                class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" class="flex-1 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
const presetCountDefaultText = document.getElementById('preset-count')?.textContent ?? '';

function filterPresetTable(query) {
  const q = query.trim().toLowerCase();
  const rows = document.querySelectorAll('tbody tr[data-search]');
  let visible = 0;
  rows.forEach(row => {
    const match = row.dataset.search.includes(q);
    row.style.display = match ? '' : 'none';
    if (match) visible++;
  });
  const counter = document.getElementById('preset-count');
  if (counter) {
    counter.textContent = q === ''
      ? presetCountDefaultText
      : visible + ' matching entries on this page';
  }
}
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$microgrids = list_user_microgrids($user['id']);

if (empty($microgrids)) {
    $pageTitle = 'Microgrids';
    $needsChart = false;
    require __DIR__ . '/includes/layout_top.php';
    echo '<div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">'
       . '<p class="mb-4 text-slate-500">You don\'t have any microgrids yet.</p>'
       . '<a href="' . e(url('microgrids.php')) . '" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Create your first microgrid</a>'
       . '</div>';
    require __DIR__ . '/includes/layout_bottom.php';
    exit;
}

$microgridId = (int) ($_GET['microgrid'] ?? $microgrids[0]['id']);
$microgrid = get_owned_microgrid($microgridId, $user['id']);
if (!$microgrid) {
    $microgrid = $microgrids[0];
    $microgridId = (int) $microgrid['id'];
}

$members = get_microgrid_members($microgridId);

// Gather each configured member's dashboard data, and sum everything up.
$memberSummaries = [];
$totals = [
    'panel_count' => 0, 'array_w_actual' => 0.0, 'array_area_sqft' => 0.0,
    'batteries_total' => 0, 'bank_kwh_actual' => 0.0,
    'inverter_cont_w' => 0.0, 'controllers_needed' => 0,
    'cost' => 0.0, 'configured_count' => 0,
    'daily_kwh_adjusted' => 0.0, // for cumulative "days of standby" below
];
$monthlyTotals = array_fill(0, 12, ['generation_kwh' => 0.0, 'consumption_kwh' => 0.0]);
$combinedGridFlow = array_fill(0, 12, ['month' => '', 'grid_import_kwh' => 0.0, 'grid_export_kwh' => 0.0]);

foreach ($members as $member) {
    $data = get_system_dashboard_data((int) $member['id']);
    $memberSummaries[] = ['system' => $member, 'data' => $data];
    if (!$data) {
        continue;
    }
    $calc = $data['calc'];
    $totals['panel_count'] += (int) $calc['panel_count'];
    $totals['array_w_actual'] += (float) $calc['array_w_actual'];
    $totals['array_area_sqft'] += (float) $calc['array_area_sqft'];
    $totals['batteries_total'] += (int) $calc['batteries_total'];
    $totals['bank_kwh_actual'] += (float) $calc['bank_kwh_actual'];
    $totals['inverter_cont_w'] += (float) $calc['inverter_cont_w'];
    $totals['controllers_needed'] += (int) $calc['controllers_needed'];
    $totals['cost'] += (float) $data['totalCost'];
    $totals['daily_kwh_adjusted'] += (float) $calc['daily_kwh_adjusted'];
    $totals['configured_count']++;

    foreach ($data['monthly'] as $i => $row) {
        $monthlyTotals[$i]['generation_kwh'] += $row['generation_kwh'];
        $monthlyTotals[$i]['consumption_kwh'] += $row['consumption_kwh'];
    }
    // Grid import/export kWh is a physical quantity per system - sum those
    // directly, then price the combined total at the microgrid's own
    // uniform rate below (never at each member's individual rate).
    foreach ($data['gridFlow'] as $i => $flow) {
        $combinedGridFlow[$i]['month'] = $flow['month'];
        $combinedGridFlow[$i]['grid_import_kwh'] += $flow['grid_import_kwh'];
        $combinedGridFlow[$i]['grid_export_kwh'] += $flow['grid_export_kwh'];
    }
}

// Cumulative days of standby: if every member's battery bank were pooled
// as one shared reserve and the grid's combined daily demand had to be
// covered from storage alone (no sun, no wind, no grid import), how many
// days would that reserve last? This deliberately ignores per-system
// "Days of Autonomy" inputs (each system's own design target) in favor of
// what the grid *actually* has on hand collectively - useful for a central
// battery hub system (no panels of its own, see is_storage_only()) that
// exists purely to extend the whole grid's runway.
$cumulativeDaysStandby = $totals['daily_kwh_adjusted'] > 0
    ? $totals['bank_kwh_actual'] / $totals['daily_kwh_adjusted']
    : null; // null = no metered demand yet across any member, so "days" is undefined

$combinedFinancials = apply_electricity_pricing(
    $combinedGridFlow,
    (float) $microgrid['buy_price_per_kwh'],
    (float) $microgrid['sell_price_per_kwh']
);

$pageTitle = 'Microgrid · ' . $microgrid['name'];
$needsChart = true;
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
  <form method="get" class="flex items-center gap-2">
    <label for="microgrid" class="text-sm font-medium text-slate-600">Microgrid:</label>
    <select id="microgrid" name="microgrid" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
      <?php foreach ($microgrids as $mg): ?>
      <option value="<?= (int) $mg['id'] ?>" <?= (int) $mg['id'] === $microgridId ? 'selected' : '' ?>><?= e($mg['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <a href="<?= e(url('microgrid_edit.php?microgrid=' . $microgridId)) ?>"
     class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    Manage Systems
  </a>
</div>

<div class="mb-6 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-500">
  This is a portfolio rollup - every number below is the sum of what each member system has independently sized
  and installed at its own site. It is not a simulation of shared/interconnected power between sites.
</div>

<?php if (empty($members)): ?>

  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="mb-4 text-slate-500">This microgrid doesn't have any systems assigned yet.</p>
    <a href="<?= e(url('microgrid_edit.php?microgrid=' . $microgridId)) ?>" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Assign systems</a>
  </div>

<?php else: ?>

<!-- Combined totals -->
<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-7">
  <?php
  $cards = [
      ['Member Systems', count($members)],
      ['Combined Panels', number_format($totals['panel_count'])],
      ['Combined Array (W)', number_format($totals['array_w_actual'])],
      ['Combined Batteries', number_format($totals['batteries_total'])],
      ['Combined Bank (kWh)', number_format($totals['bank_kwh_actual'], 1)],
      ['Cumulative Days of Standby', $cumulativeDaysStandby === null ? 'N/A' : number_format($cumulativeDaysStandby, 1)],
      ['Combined Est. Cost', money($totals['cost'])],
  ];
  foreach ($cards as [$label, $value]): ?>
  <div class="curve border border-slate-200 bg-white p-4 shadow-sm">
    <p class="text-xs font-medium text-slate-500"><?= e($label) ?></p>
    <p class="mt-1 text-2xl font-bold text-blue-900"><?= e((string) $value) ?></p>
  </div>
  <?php endforeach; ?>
</div>
<p class="mb-6 -mt-4 text-xs text-slate-400">
  Cumulative Days of Standby = combined battery bank capacity (kWh) &divide; combined daily demand (kWh) across every
  configured member - i.e. how long the grid's pooled storage alone would carry every member's load with zero sun,
  wind, or grid import. A central battery-hub member (no panels of its own) contributes capacity here without adding
  its own demand.
</p>

<?php if ($totals['configured_count'] < count($members)): ?>
<div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
  <?= count($members) - $totals['configured_count'] ?> of <?= count($members) ?> member system(s) haven't been
  configured yet (no inputs saved) - they're excluded from the totals above until you set them up.
</div>
<?php endif; ?>

<!-- Combined monthly chart -->
<div class="curve mb-6 border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="mb-4 text-sm font-semibold text-slate-700">Combined Monthly Generation vs. Consumption</h2>
  <div class="relative h-72 sm:h-96">
    <canvas id="microgridChart"></canvas>
  </div>
</div>

<!-- Combined electricity cost / income -->
<div class="curve mb-6 border border-slate-200 bg-white p-5 shadow-sm">
  <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
    <h2 class="text-sm font-semibold text-slate-700">Combined Line (Grid) Cost &amp; Income</h2>
    <span class="text-xs text-slate-400">
      Priced at the microgrid rate: $<?= number_format((float) $microgrid['buy_price_per_kwh'], 4) ?>/kWh buy ·
      $<?= number_format((float) $microgrid['sell_price_per_kwh'], 4) ?>/kWh sell
    </span>
  </div>
  <p class="mb-4 text-xs text-slate-400">
    Each member's own grid import/export kWh, summed, then priced at this microgrid's uniform rate - not each
    member's individual rate (a member currently priced independently would show a different number on its own
    Dashboard).
  </p>

  <div class="mb-4 grid grid-cols-3 gap-3">
    <div class="rounded-lg border border-slate-200 p-3">
      <p class="text-xs font-medium text-slate-500">Annual Grid Cost</p>
      <p class="mt-1 text-xl font-bold text-red-600"><?= money($combinedFinancials['annual_cost']) ?></p>
    </div>
    <div class="rounded-lg border border-slate-200 p-3">
      <p class="text-xs font-medium text-slate-500">Annual Grid Income</p>
      <p class="mt-1 text-xl font-bold text-emerald-600"><?= money($combinedFinancials['annual_income']) ?></p>
    </div>
    <div class="rounded-lg border border-slate-200 p-3">
      <p class="text-xs font-medium text-slate-500">Annual Net</p>
      <p class="mt-1 text-xl font-bold <?= $combinedFinancials['annual_net'] >= 0 ? 'text-emerald-600' : 'text-red-600' ?>"><?= money($combinedFinancials['annual_net']) ?></p>
    </div>
  </div>

  <div class="relative h-64 sm:h-80">
    <canvas id="microgridElectricityChart"></canvas>
  </div>
</div>

<!-- Member breakdown -->
<div class="curve border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="mb-4 text-sm font-semibold text-slate-700">Member Systems</h2>
  <div class="overflow-x-auto">
  <table class="min-w-full divide-y divide-slate-100 text-sm">
  <thead>
    <tr class="text-left text-xs font-medium text-slate-500">
      <th class="py-2 pr-4">System</th>
      <th class="py-2 pr-4">Owner</th>
      <th class="py-2 pr-4">First Use</th>
      <th class="py-2 pr-4 text-right">Panels</th>
      <th class="py-2 pr-4 text-right">Array (W)</th>
      <th class="py-2 pr-4 text-right">Batteries</th>
      <th class="py-2 pr-4 text-right">Bank (kWh)</th>
      <th class="py-2 pr-4 text-right">Est. Cost</th>
      <th class="py-2 pr-4"></th>
    </tr>
  </thead>
  <tbody class="divide-y divide-slate-100">
    <?php foreach ($memberSummaries as $ms): $p = $ms['system']; $d = $ms['data']; ?>
    <tr>
      <td class="py-2 pr-4 font-medium text-slate-900"><?= e(system_display_label($p)) ?></td>
      <td class="py-2 pr-4 text-slate-500"><?= $p['owner_type'] === 'grid' ? 'Grid' : 'Real Estate' ?></td>
      <td class="py-2 pr-4 text-slate-500"><?= $p['producer_rights'] === 'grid' ? 'Grid' : 'Real Estate' ?></td>
      <?php if ($d): $c = $d['calc']; ?>
      <td class="py-2 pr-4 text-right"><?= (int) $c['panel_count'] ?></td>
      <td class="py-2 pr-4 text-right"><?= number_format((float) $c['array_w_actual']) ?></td>
      <td class="py-2 pr-4 text-right"><?= (int) $c['batteries_total'] ?></td>
      <td class="py-2 pr-4 text-right"><?= number_format((float) $c['bank_kwh_actual'], 1) ?></td>
      <td class="py-2 pr-4 text-right"><?= money((float) $d['totalCost']) ?></td>
      <?php else: ?>
      <td class="py-2 pr-4 text-right text-slate-400" colspan="5">Not configured yet</td>
      <?php endif; ?>
      <td class="py-2 pr-4 text-right">
        <a href="<?= e(url('dashboard.php?system=' . $p['id'])) ?>" class="text-blue-600 hover:underline">View</a>
      </td>
    </tr>
    <?php endforeach; ?>
  </tbody>
  </table>
  </div>
</div>

<script>
const monthLabels = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const monthlyTotals = <?= json_encode(array_values($monthlyTotals)) ?>;
new Chart(document.getElementById('microgridChart'), {
  data: {
    labels: monthLabels,
    datasets: [
      { type: 'bar', label: 'Generation (kWh)', data: monthlyTotals.map(r => Math.round(r.generation_kwh)), backgroundColor: '#facc15' },
      { type: 'bar', label: 'Consumption (kWh)', data: monthlyTotals.map(r => Math.round(r.consumption_kwh)), backgroundColor: '#2563eb' },
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    scales: { y: { beginAtZero: true, title: { display: true, text: 'kWh (all member systems combined)' } } },
    plugins: { legend: { position: 'bottom' } }
  }
});

const mgFinData = <?= json_encode($combinedFinancials['rows']) ?>;
new Chart(document.getElementById('microgridElectricityChart'), {
  data: {
    labels: mgFinData.map(r => (r.month || '').slice(0, 3)),
    datasets: [
      { type: 'bar', label: 'Grid Cost ($)', data: mgFinData.map(r => -Math.round(r.cost * 100) / 100), backgroundColor: '#dc2626' },
      { type: 'bar', label: 'Grid Income ($)', data: mgFinData.map(r => Math.round(r.income * 100) / 100), backgroundColor: '#16a34a' },
      { type: 'line', label: 'Net ($)', data: mgFinData.map(r => Math.round(r.net * 100) / 100), borderColor: '#1e3a8a', backgroundColor: '#1e3a8a', tension: 0 },
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    scales: { y: { title: { display: true, text: 'USD (all member systems combined)' } } },
    plugins: { legend: { position: 'bottom' } }
  }
});
</script>

<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

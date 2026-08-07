<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$systems = list_user_systems($user['id']);

if (empty($systems)) {
    // Shouldn't normally happen (registration seeds one), but handle gracefully.
    $pageTitle = 'Dashboard';
    $needsChart = false;
    require __DIR__ . '/includes/layout_top.php';
    echo '<div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">'
       . '<p class="mb-4 text-slate-500">You don\'t have any systems yet.</p>'
       . '<a href="' . e(url('systems.php')) . '" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Create your first system</a>'
       . '</div>';
    require __DIR__ . '/includes/layout_bottom.php';
    exit;
}

$systemId = (int) ($_GET['system'] ?? $systems[0]['id']);
$system = get_owned_system($systemId, $user['id']);
if (!$system) {
    $system = $systems[0];
    $systemId = (int) $system['id'];
}

$data = get_system_dashboard_data($systemId);
$bundle = $data['bundle'] ?? null;
$calc = $data['calc'] ?? null;
$monthly = $data['monthly'] ?? null;
if ($data) {
    $mix = $data['mix'];
    $windCost = $data['windCost'];
    $generator = $data['generator'];
    $generatorResult = $data['generatorResult'];
}

$pageTitle = 'Dashboard · ' . $system['name'];
$needsChart = true;
require __DIR__ . '/includes/layout_top.php';
?>

<!-- System switcher -->
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
  <form method="get" class="flex items-center gap-2">
    <label for="system" class="text-sm font-medium text-slate-600">System:</label>
    <select id="system" name="system" onchange="this.form.submit()" class="curve border bg-white border-slate-300 px-3 py-2 text-sm">
      <?php foreach ($systems as $p): ?>
      <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $systemId ? 'selected' : '' ?>><?= e(system_display_label($p)) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <a href="<?= e(url('system_edit.php?system=' . $systemId)) ?>"
     class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    Edit Inputs
  </a>
</div>

<?php if (!$bundle || !$calc): ?>

  <div class="curve border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="mb-4 text-slate-500">This system doesn't have inputs configured yet.</p>
    <a href="<?= e(url('system_edit.php?system=' . $systemId)) ?>" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Set up inputs</a>
  </div>

<?php else:
  $inputs = $bundle['inputs'];
  $wiring = $calc['batteries_parallel'] > ($bundle['battery']['max_parallel_units'] ?? PHP_INT_MAX)
      ? $calc['independent_banks_needed'] . 'B[' . $calc['batteries_series'] . 'S x ' . $calc['parallel_per_bank'] . 'P]' //(' . $calc['batteries_total'] . ' total)
      : $calc['batteries_series'] . 'S x ' . $calc['batteries_parallel'] . 'P';
?>

<?php if (is_storage_only($inputs)): ?>
<div class="mb-4 curve border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
  <strong>Storage-only asset.</strong> No panel is selected for this system, so the Array/Roof/MPPT/Controller
  figures below are all zero on purpose - it's a battery-only design (e.g. a central storage hub in a microgrid).
</div>
<?php endif; ?>

<!-- Row 1: Array -->
<div class="small">PV Array</div>
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
  <?php
  $cards1 = [
      ['Panels Required', (int) $calc['panel_count']],
      ['Array Size (W)', number_format((float) $calc['array_w_actual'])],
      ['Roof Area (sq ft)', number_format((float) $calc['array_area_sqft'], 1)],
      ['Roof Area (sq m)', number_format((float) $calc['array_area_sqm'], 1)],
      ['Sizing PSH Used', number_format(design_psh($bundle['location'], $inputs['sizing_method'] ?? 'annual_average'), 2)
          . ' (' . ($inputs['sizing_method'] === 'worst_month' ? 'worst' : 'avg') . ')'],
  ];
  foreach ($cards1 as [$label, $value]): ?>
  <div class="curve border border-slate-200 bg-white p-4 shadow-sm">
    <p class="text-xs font-medium text-slate-500"><?= e($label) ?></p>
    <p class="mt-1 text-xl font-bold text-blue-900"><?= e((string) $value) ?></p>
  </div>
  <?php endforeach; ?>
</div>

<?php $panelLayout = !empty($calc['panel_layout_json']) ? json_decode($calc['panel_layout_json'], true) : null; ?>
<?php if ($panelLayout): ?>
<div class="small">Panel Layout by Real Estate Part</div>
<div class="mb-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
  <table class="w-full text-sm">
    <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500">
      <tr>
        <th class="px-4 py-2">Part</th>
        <th class="px-4 py-2">Efficiency</th>
        <th class="px-4 py-2">Panels</th>
        <th class="px-4 py-2">Area Used</th>
        <th class="px-4 py-2">Max Area</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-slate-100">
      <?php foreach ($panelLayout['rows'] as $row): ?>
      <tr>
        <td class="px-4 py-2 font-medium text-slate-900"><?= e($row['part_name']) ?></td>
        <td class="px-4 py-2 text-slate-600"><?= number_format($row['efficiency_percent'], 0) ?>%</td>
        <td class="px-4 py-2 text-slate-600"><?= (int) $row['panels'] ?></td>
        <td class="px-4 py-2 text-slate-600"><?= number_format($row['area_used_sqft'], 1) ?> sq ft</td>
        <td class="px-4 py-2 text-slate-600"><?= number_format($row['max_area_sqft'], 1) ?> sq ft</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($panelLayout['shortfall_w'] > 0): ?>
  <div class="border-t border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
    <strong>Not enough area.</strong> These Parts only fit enough panels for
    <?= number_format($panelLayout['total_effective_w']) ?>W of the <?= number_format($calc['array_w_needed']) ?>W needed -
    short by <?= number_format($panelLayout['shortfall_w']) ?>W (about <?= $panelLayout['shortfall_panels'] ?> more panels).
    Add area to an existing Part or a new one on the
    <a href="<?= e(url('real_estate.php')) ?>" class="underline">Real Estate</a> page.
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>



<!-- Row 2: Inverter / MPPT -->
<div class="small">Inverter / MPPT</div>
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
  <?php
  $cards3 = [
      ['Inverter Cont. (kW)', number_format((float) $calc['inverter_cont_w'] / 1000, 2)],
      ['Inverter Surge (kW)', number_format((float) $calc['inverter_surge_w'] / 1000, 2)],
      ['MPPT Rating (A)', number_format((float) $calc['mppt_amp_recommended'], 1)],
      ['Controllers Needed', (int) $calc['controllers_needed']],
      ['Amps / Controller', number_format((float) $calc['amps_per_controller'], 1)],
      //['Est. Hardware Cost', money($data['totalCost'])],
  ];
  foreach ($cards3 as [$label, $value]): ?>
  <div class="curve border border-slate-200 bg-white p-4 shadow-sm">
    <p class="text-xs font-medium text-slate-500"><?= e($label) ?></p>
    <p class="mt-1 text-xl font-bold text-blue-900"><?= e((string) $value) ?></p>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($calc['controllers_needed'] > 1): ?>
<div class="mb-6 curve border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
  Split the array across <strong><?= (int) $calc['controllers_needed'] ?> controllers</strong>:
  about <?= (int) $calc['panels_per_controller'] ?> panels
  (<?= number_format((float) $calc['watts_per_controller']) ?>W) per controller.
</div>
<?php endif; ?>


<!-- Row 3: Battery bank -->
<div class="small">Battery bank</div>
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
  <?php
  $cards2 = [
      ['Total Batteries', (int) $calc['batteries_total']],
      ['Wiring Config', $wiring],
      ['Bank Capacity (Ah)', number_format((float) $calc['bank_ah_actual'])],
      ['Bank Capacity (kWh)', number_format((float) $calc['bank_kwh_actual'], 2)],
      ['Days of Autonomy', (float) $inputs['days_autonomy']],
  ];
  foreach ($cards2 as [$label, $value]): ?>
  <div class="curve border border-slate-200 bg-white p-4 shadow-sm">
    <p class="text-xs font-medium text-slate-500"><?= e($label) ?></p>
    <p class="mt-1 text-xl font-bold text-blue-900"><?= e((string) $value) ?></p>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($calc['battery_exceeds_max']): ?>
<div class="mb-4 curve border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
  <strong>Exceeds max parallel rating.</strong> This battery's manufacturer caps parallel strings at
  <?= (int) $bundle['battery']['max_parallel_units'] ?>; your design needs <?= (int) $calc['batteries_parallel'] ?>.
  Split into <?= (int) $calc['independent_banks_needed'] ?> independent banks as shown above.
</div>
<?php endif; ?>



<!-- Monthly chart -->
<div class="curve border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="mb-4 text-sm font-semibold text-slate-700">Monthly Solar Generation vs. Consumption</h2>
  <div class="relative h-72 sm:h-96">
    <canvas id="monthlyChart"></canvas>
  </div>
</div>

<!-- Electricity cost / income -->
<?php $fin = $data['financials']; $priceInfo = $data['priceInfo']; ?>
<div class="curve mt-4 border border-slate-200 bg-white p-5 shadow-sm">
  <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
    <h2 class="text-sm font-semibold text-slate-700">Line (Grid) Cost &amp; Income</h2>
    <span class="text-xs text-slate-400">
      Priced <?= $priceInfo['source'] === 'microgrid' ? 'via microgrid ' . e($priceInfo['microgrid']['name']) : 'at system level' ?>:
      $<?= number_format($priceInfo['buy'], 4) ?>/kWh buy · $<?= number_format($priceInfo['sell'], 4) ?>/kWh sell
    </span>
  </div>
  <p class="mb-4 text-xs text-slate-400">Based on the grid import/export estimate from the source mix above - not a metered/actual bill.</p>

  <div class="mb-4 grid grid-cols-3 gap-3">
    <div class="rounded-lg border border-slate-200 p-3">
      <p class="text-xs font-medium text-slate-500">Annual Grid Cost</p>
      <p class="mt-1 text-xl font-bold text-red-600"><?= money($fin['annual_cost']) ?></p>
    </div>
    <div class="rounded-lg border border-slate-200 p-3">
      <p class="text-xs font-medium text-slate-500">Annual Grid Income</p>
      <p class="mt-1 text-xl font-bold text-emerald-600"><?= money($fin['annual_income']) ?></p>
    </div>
    <div class="rounded-lg border border-slate-200 p-3">
      <p class="text-xs font-medium text-slate-500">Annual Net</p>
      <p class="mt-1 text-xl font-bold <?= $fin['annual_net'] >= 0 ? 'text-emerald-600' : 'text-red-600' ?>"><?= money($fin['annual_net']) ?></p>
    </div>
  </div>

  <div class="relative h-64 sm:h-80">
    <canvas id="electricityChart"></canvas>
  </div>
</div>

<!-- Energy source mix -->
<div class="curve border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="mb-1 text-sm font-semibold text-slate-700">Energy Source Mix &amp; Dispatch Order</h2>
  <p class="mb-4 text-xs text-slate-400">Sources are used in priority order (lowest number first). Edit this on the Inputs form.</p>
  <div class="overflow-x-auto">
  <table class="min-w-full divide-y divide-slate-100 text-sm">
  <thead>
    <tr class="text-left text-xs font-medium text-slate-500">
      <th class="py-2 pr-4">#</th>
      <th class="py-2 pr-4">Source</th>
      <th class="py-2 pr-4 text-right">Target %</th>
      <th class="py-2 pr-4 text-right">Est. Daily kWh</th>
      <th class="py-2 pr-4 text-right">Units Needed</th>
    </tr>
  </thead>
  <tbody class="divide-y divide-slate-100">
    <?php foreach ($mix['rows'] as $row): $isLine = $row['type'] === 'line'; ?>
    <tr class="<?= $isLine ? ($row['target_percent'] < 0 ? 'bg-emerald-50' : 'bg-slate-50') : '' ?>">
      <td class="py-2 pr-4 text-slate-400"><?= $isLine ? '-' : (int) $row['priority'] ?></td>
      <td class="py-2 pr-4 font-medium <?= $isLine ? 'text-slate-600' : 'text-slate-900' ?>"><?= e($row['label']) ?></td>
      <td class="py-2 pr-4 text-right"><?= number_format($row['target_percent'], 0) ?>%</td>
      <td class="py-2 pr-4 text-right"><?= number_format($row['estimated_daily_kwh'], 1) ?></td>
      <td class="py-2 pr-4 text-right"><?= isset($row['turbines_needed']) ? (int) $row['turbines_needed'] . ' turbine(s)' : '-' ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if ($generator): ?>
    <tr class="bg-amber-50">
      <td class="py-2 pr-4 text-slate-400">-</td>
      <td class="py-2 pr-4 font-medium text-slate-600"><?= e($generator['brand'] . ' ' . $generator['model']) ?> (backup)</td>
      <td class="py-2 pr-4 text-right text-slate-400">-</td>
      <td class="py-2 pr-4 text-right text-slate-400">-</td>
      <td class="py-2 pr-4 text-right text-xs text-amber-700">activates if Line is down</td>
    </tr>
    <?php endif; ?>
  </tbody>
  </table>
  </div>
  <?php if ($mix['is_exporting']): ?>
  <p class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-700">
    Your sources total <?= number_format($mix['total_target_percent'], 0) ?>% of demand - the surplus
    (<?= number_format(abs($mix['line_percent']), 0) ?>%) is available to export to the grid, which may
    qualify for net-metering credit or income depending on your utility's policy.
  </p>
  <?php endif; ?>
</div>

<!-- Backup generator -->
<?php if ($generator): ?>
<div class="curve mt-4 border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="mb-3 text-sm font-semibold text-slate-700">Backup Generator</h2>
  <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4">
    <div><dt class="text-slate-500">Selected Unit</dt><dd class="font-medium text-slate-900"><?= e($generatorResult['label']) ?></dd></div>
    <div><dt class="text-slate-500">Covers Peak Load?</dt>
      <dd class="font-medium <?= $generatorResult['covers_load'] ? 'text-emerald-600' : 'text-red-600' ?>">
        <?= $generatorResult['covers_load'] ? 'Yes' : 'No - undersized' ?>
        (<?= number_format($generatorResult['rated_watts']) ?>W vs. <?= number_format($generatorResult['required_continuous_w']) ?>W needed)
      </dd>
    </div>
    <div><dt class="text-slate-500">Fuel for <?= number_format($generatorResult['backup_hours'], 0) ?>h Backup</dt>
      <dd class="font-medium text-slate-900">
        <?= $generatorResult['fuel_needed_gallons'] !== null ? number_format($generatorResult['fuel_needed_gallons'], 1) . ' gal (' . e($generatorResult['fuel_type']) . ')' : 'Unknown burn rate' ?>
      </dd>
    </div>
    <div><dt class="text-slate-500">Cost</dt><dd class="font-medium text-slate-900"><?= money($generatorResult['cost']) ?></dd></div>
  </dl>
  <?php if (!$generatorResult['covers_load']): ?>
  <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">
    This generator's continuous rating is below your sized peak load - it may not run everything at once during an
    outage. Choose a larger unit or plan to shed some loads while on generator power.
  </p>
  <?php endif; ?>
  <p class="mt-3 text-xs text-slate-400">Activates only when Line (Grid) is unavailable - not part of day-to-day dispatch above.</p>
</div>
<?php endif; ?>

<!-- Cost breakdown -->
<div class="mt-4 curve border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="mb-3 text-sm font-semibold text-slate-700">Estimated Hardware Cost</h2>
  <dl class="divide-y divide-slate-100 text-sm">
    <div class="flex justify-between py-2"><dt class="text-slate-500">Solar Panels</dt><dd class="font-medium text-slate-900"><?= money((float) $calc['cost_panels']) ?></dd></div>
    <div class="flex justify-between py-2"><dt class="text-slate-500">Charge Controller(s)</dt><dd class="font-medium text-slate-900"><?= money((float) $calc['cost_controllers']) ?></dd></div>
    <div class="flex justify-between py-2"><dt class="text-slate-500">Batteries</dt><dd class="font-medium text-slate-900"><?= money((float) $calc['cost_batteries']) ?></dd></div>
    <?php if ($windCost > 0): ?>
    <div class="flex justify-between py-2"><dt class="text-slate-500">Wind Turbine(s)</dt><dd class="font-medium text-slate-900"><?= money($windCost) ?></dd></div>
    <?php endif; ?>
    <?php if ($generatorResult): ?>
    <div class="flex justify-between py-2"><dt class="text-slate-500">Backup Generator</dt><dd class="font-medium text-slate-900"><?= money($generatorResult['cost']) ?></dd></div>
    <?php endif; ?>
    <div class="flex justify-between py-2 text-base"><dt class="font-semibold text-slate-900">Total</dt><dd class="font-bold text-blue-900"><?= money($data['totalCost']) ?></dd></div>
  </dl>
  <p class="mt-3 text-xs text-slate-400">Excludes wiring, breakers, racking, permits, shipping, tax, and labor.</p>
</div>

<script>
const monthlyData = <?= json_encode($monthly) ?>;
const ctx = document.getElementById('monthlyChart');
new Chart(ctx, {
  data: {
    labels: monthlyData.map(r => r.month.slice(0, 3)),
    datasets: [
      { type: 'bar', label: 'Generation (kWh)', data: monthlyData.map(r => Math.round(r.generation_kwh)), backgroundColor: '#facc15', order: 2 }, //#f59e0b
      { type: 'bar', label: 'Consumption (kWh)', data: monthlyData.map(r => Math.round(r.consumption_kwh)), backgroundColor: '#2563eb', order: 2 },
      { type: 'line', label: 'Surplus / (Deficit)', data: monthlyData.map(r => Math.round(r.net_kwh)), borderColor: '#dc2626', backgroundColor: '#dc2626', yAxisID: 'y1', tension: 0, order: 1 },
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    scales: {
      y: { beginAtZero: true, title: { display: true, text: 'kWh' } },
      y1: { beginAtZero: false, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Surplus / Deficit (kWh)' } }
    },
    plugins: { legend: { position: 'bottom' } }
  }
});

const finData = <?= json_encode($fin['rows']) ?>;
new Chart(document.getElementById('electricityChart'), {
  data: {
    labels: finData.map(r => r.month.slice(0, 3)),
    datasets: [
      { type: 'bar', label: 'Grid Cost ($)', data: finData.map(r => -Math.round(r.cost * 100) / 100), backgroundColor: '#dc2626' },
      { type: 'bar', label: 'Grid Income ($)', data: finData.map(r => Math.round(r.income * 100) / 100), backgroundColor: '#16a34a' },
      { type: 'line', label: 'Net ($)', data: finData.map(r => Math.round(r.net * 100) / 100), borderColor: '#1e3a8a', backgroundColor: '#1e3a8a', tension: 0 },
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    scales: { y: { title: { display: true, text: 'USD' } } },
    plugins: { legend: { position: 'bottom' } }
  }
});
</script>

<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

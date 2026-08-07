<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$systemId = (int) ($_GET['system'] ?? $_POST['system_id'] ?? 0);
$system = get_owned_system($systemId, $user['id']);

if (!$system) {
    flash_set('error', 'System not found.');
    redirect('systems.php');
}

$systemMicrogrids = get_system_microgrids($systemId);
$priceIsLocked = !empty($systemMicrogrids);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_role') {
    csrf_verify();
    update_system_details($systemId, $user['id'], [
        'name' => $system['name'],
        'real_estate_id' => (int) $system['real_estate_id'],
        'owner_type' => $_POST['owner_type'] ?? 'real_estate',
        'producer_rights' => $_POST['producer_rights'] ?? 'real_estate',
    ]);
    flash_set('success', 'Grid participation settings saved.');
    redirect('system_edit.php?system=' . $systemId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $data = [
        'system_voltage' => (int) ($_POST['system_voltage'] ?? 48),
        'battery_id' => (int) ($_POST['battery_id'] ?? 0),
        'dod_limit' => ((float) ($_POST['dod_limit_pct'] ?? 80)) / 100.0,
        'days_autonomy' => (float) ($_POST['days_autonomy'] ?? 2),
        'annual_kwh' => (float) ($_POST['annual_kwh'] ?? 0),
        'location_id' => (int) ($_POST['location_id'] ?? 0),
        'sizing_method' => ($_POST['sizing_method'] ?? 'annual_average') === 'worst_month' ? 'worst_month' : 'annual_average',
        'system_loss_pct' => ((float) ($_POST['system_loss_pct'] ?? 20)) / 100.0,
        'derate_factor' => ((float) ($_POST['derate_factor'] ?? 80)) / 100.0,
        'peak_load_w' => (float) ($_POST['peak_load_w'] ?? 0),
        'inverter_safety_factor' => (float) ($_POST['inverter_safety_factor'] ?? 1.25),
        'surge_multiplier' => (float) ($_POST['surge_multiplier'] ?? 2.0),
        'mppt_safety_factor' => (float) ($_POST['mppt_safety_factor'] ?? 1.25),
    ];
    // panel_id / mppt_id are set below (None-aware: 0 => NULL).

    // Electricity pricing: only editable when this system isn't in a
    // microgrid (a microgrid dictates one uniform rate for all members) -
    // otherwise keep whatever is already saved, since the fields won't be
    // present in the submitted form at all.
    if ($priceIsLocked) {
        $data['buy_price_per_kwh'] = (float) ($system['buy_price_per_kwh'] ?? 0.15);
        $data['sell_price_per_kwh'] = (float) ($system['sell_price_per_kwh'] ?? 0.10);
        $existingInputsRow = get_inputs_bundle($systemId);
        if ($existingInputsRow) {
            $data['buy_price_per_kwh'] = (float) $existingInputsRow['inputs']['buy_price_per_kwh'];
            $data['sell_price_per_kwh'] = (float) $existingInputsRow['inputs']['sell_price_per_kwh'];
        }
    } else {
        $data['buy_price_per_kwh'] = (float) ($_POST['buy_price_per_kwh'] ?? 0.15);
        $data['sell_price_per_kwh'] = (float) ($_POST['sell_price_per_kwh'] ?? 0.10);
        if ($data['buy_price_per_kwh'] < 0 || $data['sell_price_per_kwh'] < 0) {
            $errors[] = 'Electricity prices cannot be negative.';
        }
    }

    if (!in_array($data['system_voltage'], [12, 24, 48], true)) {
        $errors[] = 'System bank voltage must be 12, 24, or 48V.';
    }
    if ($data['annual_kwh'] < 0) {
        $errors[] = 'Annual electricity usage cannot be negative.';
    }
    if ($data['dod_limit'] <= 0 || $data['dod_limit'] > 1) {
        $errors[] = 'Depth of Discharge must be between 1% and 100%.';
    }
    if ($data['days_autonomy'] <= 0) {
        $errors[] = 'Days of autonomy must be greater than zero.';
    }
    if ($data['peak_load_w'] <= 0) {
        $errors[] = 'Peak continuous load must be greater than zero.';
    }
    foreach (['battery_id' => 'battery_db', 'location_id' => 'location_db'] as $field => $table) {
        if (!fetch_by_id($table, $data[$field])) {
            $errors[] = 'Please choose a valid ' . str_replace('_id', '', $field) . '.';
        }
    }

    // Solar panel - "None" (0) means this is a storage-only ("battery-only")
    // asset with no panels of its own, e.g. a central battery hub in a
    // microgrid. A charge controller (MPPT) only makes sense if a panel is
    // actually selected, so "None" panel forces "None" controller too.
    $panelId = (int) ($_POST['panel_id'] ?? 0);
    $data['panel_id'] = null;
    if ($panelId) {
        if (!fetch_by_id('panel_db', $panelId)) {
            $errors[] = 'Please choose a valid solar panel, or select None.';
        } else {
            $data['panel_id'] = $panelId;
        }
    }

    // A charge controller only matters if there's a panel to charge from -
    // if the panel is None, the controller is automatically None too and
    // isn't required. If a panel *is* selected, a controller is required
    // (an array with no controller isn't a meaningful design).
    $mpptId = (int) ($_POST['mppt_id'] ?? 0);
    $data['mppt_id'] = null;
    if ($data['panel_id'] !== null) {
        if (!$mpptId || !fetch_by_id('mppt_db', $mpptId)) {
            $errors[] = 'Please choose a valid charge controller (a panel is selected, so a controller is required).';
        } else {
            $data['mppt_id'] = $mpptId;
        }
    }

    // Energy source mix (parallel POST arrays, one entry per row)
    $sourceTypes = $_POST['source_type'] ?? [];
    $sourceLabels = $_POST['source_label'] ?? [];
    $sourcePercents = $_POST['source_target_percent'] ?? [];
    $sourcePriorities = $_POST['source_priority'] ?? [];
    $sourceWindIds = $_POST['source_wind_id'] ?? [];
    $sourcePrices = $_POST['source_price_usd'] ?? [];

    $energySources = [];
    foreach ($sourceTypes as $i => $type) {
        $type = in_array($type, ['solar', 'wind', 'other'], true) ? $type : 'other';
        $percent = (float) ($sourcePercents[$i] ?? 0);
        if ($percent < 0) {
            $errors[] = 'Energy source percentages cannot be negative.';
        }
        $row = [
            'source_type' => $type,
            'label' => trim($sourceLabels[$i] ?? ''),
            'target_percent' => $percent,
            'priority' => (int) ($sourcePriorities[$i] ?? ($i + 1)),
            'wind_id' => null,
            'rated_watts' => null,
            'capacity_factor' => null,
            'price_usd' => $sourcePrices[$i] !== '' ? (float) $sourcePrices[$i] : null,
        ];
        if ($type === 'wind') {
            $windId = (int) ($sourceWindIds[$i] ?? 0);
            if (!$windId || !fetch_by_id('wind_db', $windId)) {
                $errors[] = 'Please choose a wind turbine product for each Wind source.';
            }
            $row['wind_id'] = $windId ?: null;
        }
        $energySources[] = $row;
    }
    // No minimum required anymore: a storage-only ("battery-only") asset
    // legitimately has zero generation sources (see is_storage_only()) - the
    // grid/line row alone will cover 100% of its (possibly zero) demand.
    // A Solar source does still require an actual panel to be selected,
    // since that's what the sizing math is sizing.
    if ($data['panel_id'] === null && in_array('solar', array_column($energySources, 'source_type'), true)) {
        $errors[] = 'A Solar energy source needs a panel selected in Section 5 - choose a panel, or remove the Solar source.';
    }

    // Backup generator (optional - blank/0 means "None")
    $generatorId = (int) ($_POST['generator_id'] ?? 0);
    $data['generator_id'] = null;
    if ($generatorId) {
        if (!fetch_by_id('generator_db', $generatorId)) {
            $errors[] = 'Please choose a valid backup generator, or select None.';
        } else {
            $data['generator_id'] = $generatorId;
        }
    }
    $data['generator_backup_hours'] = (float) ($_POST['generator_backup_hours'] ?? 24);
    if ($data['generator_backup_hours'] <= 0) {
        $errors[] = 'Backup runtime must be greater than zero.';
    }

    if (empty($errors)) {
        $existing = db()->prepare('SELECT id FROM inputs WHERE system_id = ?');
        $existing->execute([$systemId]);

        if ($existing->fetch()) {
            $sql = 'UPDATE inputs SET system_voltage=:system_voltage, battery_id=:battery_id, dod_limit=:dod_limit,
                    days_autonomy=:days_autonomy, annual_kwh=:annual_kwh, location_id=:location_id,
                    sizing_method=:sizing_method,
                    buy_price_per_kwh=:buy_price_per_kwh, sell_price_per_kwh=:sell_price_per_kwh,
                    system_loss_pct=:system_loss_pct, derate_factor=:derate_factor, peak_load_w=:peak_load_w,
                    inverter_safety_factor=:inverter_safety_factor, surge_multiplier=:surge_multiplier,
                    panel_id=:panel_id, mppt_id=:mppt_id, mppt_safety_factor=:mppt_safety_factor,
                    generator_id=:generator_id, generator_backup_hours=:generator_backup_hours
                    WHERE system_id=:system_id';
        } else {
            $sql = 'INSERT INTO inputs (system_voltage, battery_id, dod_limit, days_autonomy, annual_kwh,
                    location_id, sizing_method, buy_price_per_kwh, sell_price_per_kwh,
                    system_loss_pct, derate_factor, peak_load_w, inverter_safety_factor,
                    surge_multiplier, panel_id, mppt_id, mppt_safety_factor, generator_id, generator_backup_hours, system_id)
                    VALUES (:system_voltage, :battery_id, :dod_limit, :days_autonomy, :annual_kwh,
                    :location_id, :sizing_method, :buy_price_per_kwh, :sell_price_per_kwh,
                    :system_loss_pct, :derate_factor, :peak_load_w, :inverter_safety_factor,
                    :surge_multiplier, :panel_id, :mppt_id, :mppt_safety_factor, :generator_id, :generator_backup_hours, :system_id)';
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($data + ['system_id' => $systemId]);

        save_energy_sources($systemId, $energySources);
        recalculate_system($systemId);
        flash_set('success', 'Inputs saved and system recalculated.');
        redirect('dashboard.php?system=' . $systemId);
    }
}

// Load current values: POST data on validation failure, else saved inputs, else sensible defaults
$bundle = get_inputs_bundle($systemId);
$saved = $bundle['inputs'] ?? null;

$val = function (string $key, $default) use ($saved) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return $_POST[$key] ?? $default;
    }
    return $saved[$key] ?? $default;
};

$panels = list_presets('panel_db', $user['id']);
$mppts = list_presets('mppt_db', $user['id']);
$batteries = list_presets('battery_db', $user['id']);
$winds = list_presets('wind_db', $user['id']);
$generators = list_presets('generator_db', $user['id']);
$locations = list_locations($user['id']);

// Flat list for the type-ahead location combobox (Section 2) - id, a
// display label, and a lowercase search blob (city+state+country) so
// typing any part of a long, 250+-entry list jumps straight to a match.
$locationOptions = array_map(function ($loc) {
    $label = $loc['city'] !== '' ? $loc['city'] . ($loc['state'] !== '' ? ', ' . $loc['state'] : '') : $loc['name'];
    return [
        'id' => (int) $loc['id'],
        'label' => $label,
        'search' => strtolower($loc['city'] . ' ' . $loc['state'] . ' ' . $loc['country'] . ' ' . $loc['name']),
    ];
}, $locations);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors)) {
    // Redisplay exactly what the user typed, including invalid rows.
    $displaySources = [];
    $types = $_POST['source_type'] ?? [];
    foreach ($types as $i => $type) {
        $displaySources[] = [
            'source_type' => $type,
            'label' => $_POST['source_label'][$i] ?? '',
            'target_percent' => $_POST['source_target_percent'][$i] ?? '',
            'priority' => $_POST['source_priority'][$i] ?? ($i + 1),
            'wind_id' => $_POST['source_wind_id'][$i] ?? '',
            'price_usd' => $_POST['source_price_usd'][$i] ?? '',
        ];
    }
} else {
    $saved_sources = get_energy_sources($systemId);
    $displaySources = array_map(fn($s) => [
        'source_type' => $s['source_type'],
        'label' => $s['label'] ?? '',
        'target_percent' => $s['target_percent'],
        'priority' => $s['priority'] ?? 1,
        'wind_id' => $s['wind_id'] ?? '',
        'price_usd' => $s['price_usd'] ?? '',
    ], $saved_sources);
    // Only pre-fill a starter "Solar 100%" row for a genuinely brand-new,
    // never-configured system ($saved === null, i.e. no inputs row exists
    // yet). Once a system has been saved at least once, an empty source
    // list is respected as-is - it's the intentional state for a
    // storage-only ("battery-only") asset, not something to paper over.
    if (empty($displaySources) && !$saved) {
        $displaySources = [['source_type' => 'solar', 'label' => 'Solar', 'target_percent' => 100,
            'priority' => 1, 'wind_id' => '', 'price_usd' => '']];
    }
}

$selSystemVoltage = (int) $val('system_voltage', 48);
$selBattery = (int) $val('battery_id', $batteries[0]['id'] ?? 0);
$selDodPct = $saved ? round(((float) $saved['dod_limit']) * 100) : (int) $val('dod_limit_pct', 80);
$selAutonomy = $val('days_autonomy', 2);
$selAnnualKwh = $val('annual_kwh', 10950);
$selLocation = (int) $val('location_id', $locations[0]['id'] ?? 0);
$selLocationOpt = null;
foreach ($locationOptions as $opt) {
    if ($opt['id'] === $selLocation) { $selLocationOpt = $opt; break; }
}
$selLocationLabel = $selLocationOpt['label'] ?? '';
$selSizingMethod = $val('sizing_method', 'annual_average');
$selLossPct = $saved ? round(((float) $saved['system_loss_pct']) * 100) : (int) $val('system_loss_pct', 20);
$selDeratePct = $saved ? round(((float) $saved['derate_factor']) * 100) : (int) $val('derate_factor', 80);
$selPeakLoad = $val('peak_load_w', 3000);
$selInvSafety = $val('inverter_safety_factor', 1.25);
$selSurgeMult = $val('surge_multiplier', 2.0);
// Panel/MPPT: 0 means "None". Handled separately from $val() because a
// saved NULL must resolve to 0 (None), not silently fall back to the first
// preset in the list - PHP's ?? treats a stored NULL the same as "absent".
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selPanel = (int) ($_POST['panel_id'] ?? 0);
    $selMppt = (int) ($_POST['mppt_id'] ?? 0);
} elseif ($saved) {
    $selPanel = $saved['panel_id'] !== null ? (int) $saved['panel_id'] : 0;
    $selMppt = $saved['mppt_id'] !== null ? (int) $saved['mppt_id'] : 0;
} else {
    // Brand-new system, never configured: default to the first available
    // preset of each, same as before this feature existed.
    $selPanel = (int) ($panels[0]['id'] ?? 0);
    $selMppt = (int) ($mppts[0]['id'] ?? 0);
}
$selMpptSafety = $val('mppt_safety_factor', 1.25);
$selGenerator = (int) $val('generator_id', 0);
$selGeneratorHours = $val('generator_backup_hours', 24);
$selBuyPrice = $priceIsLocked ? (float) $systemMicrogrids[0]['buy_price_per_kwh'] : $val('buy_price_per_kwh', 0.15);
$selSellPrice = $priceIsLocked ? (float) $systemMicrogrids[0]['sell_price_per_kwh'] : $val('sell_price_per_kwh', 0.10);

$pageTitle = 'Edit Inputs · ' . system_display_label($system);
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
  <div>
    <a href="<?= e(url('systems.php')) ?>" class="text-xs font-medium text-slate-400 hover:text-slate-600">&larr; All Systems</a>
    <h1 class="text-lg font-semibold text-slate-900"><?= e(system_display_label($system)) ?></h1>
    <?php if (system_address_line($system) !== ''): ?>
    <p class="text-sm text-slate-400"><?= e($system['name']) ?></p>
    <?php endif; ?>
  </div>
  <button type="button" onclick="window.location='<?= e(url('real_estate.php?real_estate=' . $system['real_estate_id'])) ?>'"
          class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">
    Edit address / contact &rarr;
  </button>
</div>

<div class="mb-6 rounded-xl border border-slate-200 bg-white p-4">
  <h3 class="mb-2 text-sm font-semibold text-slate-700">Grid Participation</h3>
  <form method="post" class="flex flex-wrap items-end gap-3">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_role">
    <input type="hidden" name="system_id" value="<?= $systemId ?>">
    <div>
      <label class="mb-1 block text-xs text-slate-500" for="owner_type">Hardware owned by</label>
      <select name="owner_type" id="owner_type" class="field">
        <option value="real_estate" <?= $system['owner_type'] === 'real_estate' ? 'selected' : '' ?>>Real Estate (host)</option>
        <option value="grid" <?= $system['owner_type'] === 'grid' ? 'selected' : '' ?>>Grid (Managing Operator)</option>
      </select>
    </div>
    <?php if (!empty($systemMicrogrids)): ?>
    <div>
      <label class="mb-1 block text-xs text-slate-500" for="producer_rights">First use of this System's production</label>
      <select name="producer_rights" id="producer_rights" class="field">
        <option value="real_estate" <?= $system['producer_rights'] === 'real_estate' ? 'selected' : '' ?>>Real Estate (host uses it first)</option>
        <option value="grid" <?= $system['producer_rights'] === 'grid' ? 'selected' : '' ?>>Grid (shared to the microgrid first)</option>
      </select>
    </div>
    <?php else: ?>
    <p class="text-xs text-slate-400">Add this System to a microgrid to set who gets first use of its production.</p>
    <?php endif; ?>
    <button type="submit" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">Save</button>
  </form>
</div>

<?php if (!empty($errors)): ?>
<div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
  <p class="font-medium">Please fix the following:</p>
  <ul class="mt-1 list-disc pl-5">
    <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<form method="post" class="space-y-6 pb-24">
  <?= csrf_field() ?>
  <input type="hidden" name="system_id" value="<?= (int) $systemId ?>">

  <!-- Section 1: Battery Bank Configuration -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">1. Battery Bank Configuration</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">System Bank Voltage</label>
        <select name="system_voltage" class="field">
          <?php foreach ([12, 24, 48] as $v): ?>
          <option value="<?= $v ?>" <?= $selSystemVoltage === $v ? 'selected' : '' ?>><?= $v ?>V</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="sm:col-span-2 lg:col-span-2">
        <label class="mb-1 block text-sm font-medium text-slate-700">Battery Selection</label>
        <select name="battery_id" class="field">
          <?php foreach ($batteries as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= $selBattery === (int) $b['id'] ? 'selected' : '' ?>>
            <?= e($b['brand'] . ' ' . $b['model'] . ' (' . $b['nominal_voltage'] . 'V ' . $b['capacity_ah'] . 'Ah)') ?>
          </option>
          <?php endforeach; ?>
        </select>
        <p class="mt-1 text-xs text-slate-400">Manage the battery list on the Presets page.</p>
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Depth of Discharge Limit</label>
        <div class="relative">
          <input type="number" name="dod_limit_pct" step="1" min="1" max="100" value="<?= e((string) $selDodPct) ?>" class="field pr-8">
          <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">%</span>
        </div>
        <p class="mt-1 text-xs text-slate-400">50% lead-acid, 80-100% LiFePO4</p>
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Days of Autonomy</label>
        <input type="number" name="days_autonomy" step="0.5" min="0.5" value="<?= e((string) $selAutonomy) ?>" class="field">
      </div>
    </div>
  </section>

  <!-- Section 2: Location & Consumption -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">2. Location &amp; Consumption</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2">
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Annual Electricity Usage (kWh)</label>
        <input type="number" name="annual_kwh" step="1" min="0" value="<?= e((string) $selAnnualKwh) ?>" class="field">
        <p class="mt-1 text-xs text-slate-400">0 is allowed for a storage-only asset with no metered load of its own.</p>
      </div>
      <div class="relative"
           x-data="locationPicker(<?= htmlspecialchars(json_encode($locationOptions), ENT_QUOTES) ?>, <?= (int) $selLocation ?>, <?= htmlspecialchars(json_encode($selLocationLabel)) ?>)">
        <label class="mb-1 block text-sm font-medium text-slate-700">Location</label>
        <input type="hidden" name="location_id" :value="selectedId">
        <input type="text" x-model="query" @focus="open = true" @input="open = true"
               @keydown.escape="open = false" @keydown.down.prevent="highlightNext()" @keydown.up.prevent="highlightPrev()"
               @keydown.enter.prevent="chooseHighlighted()"
               placeholder="Type to search 250+ cities..." autocomplete="off" class="field">
        <div x-show="open" x-cloak @click.outside="closeAndResync()"
             class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
          <template x-for="(loc, idx) in filtered()" :key="loc.id">
            <button type="button" @click="choose(loc)"
                    class="block w-full px-3 py-2 text-left text-sm hover:bg-blue-50"
                    :class="idx === highlighted ? 'bg-blue-50' : ''"
                    x-text="loc.label"></button>
          </template>
          <div x-show="filtered().length === 0" class="px-3 py-2 text-sm text-slate-400">No matches</div>
        </div>
        <p class="mt-1 text-xs text-slate-400">Peak Sun Hours are pulled from this location automatically.</p>
      </div>
      <div class="sm:col-span-2">
        <label class="mb-1 block text-sm font-medium text-slate-700">Array Sizing Basis</label>
        <select name="sizing_method" class="field">
          <option value="annual_average" <?= $selSizingMethod === 'annual_average' ? 'selected' : '' ?>>Annual Average PSH (cheaper, may run a deficit in low-sun months)</option>
          <option value="worst_month" <?= $selSizingMethod === 'worst_month' ? 'selected' : '' ?>>Worst Month PSH (larger array, covers every month year-round)</option>
        </select>
        <p class="mt-1 text-xs text-slate-400">"Worst Month" sizes the array against your location's single lowest-sun month, so no month runs a deficit - at the cost of more panels and surplus generation the rest of the year.</p>
      </div>
    </div>
  </section>

  <!-- Section 3: Energy Source Mix -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm" x-data="energyMix(<?= htmlspecialchars(json_encode($displaySources), ENT_QUOTES) ?>)">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">3. Energy Source Mix</h2>
    <div class="p-5">
      <p class="mb-4 text-sm text-slate-500">
        What share of daily demand should each source cover? The array is sized to whatever percent you give Solar
        here (not automatically 100%). Anything left over - or, if your sources total more than 100%, the surplus -
        is automatically handled by the grid/line, shown as a read-only row below.
      </p>

      <div class="space-y-3">
        <template x-for="(row, i) in rows" :key="i">
          <div class="rounded-lg border border-slate-200 p-3">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-end">
              <div class="sm:col-span-2">
                <label class="lbl">Source</label>
                <select :name="'source_type[]'" x-model="row.source_type" class="field">
                  <option value="solar">Solar</option>
                  <option value="wind">Wind</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div class="sm:col-span-2">
                <label class="lbl">Label (optional)</label>
                <input type="text" :name="'source_label[]'" x-model="row.label" placeholder="e.g. Rooftop array" class="field">
              </div>
              <div class="sm:col-span-1">
                <label class="lbl" title="Dispatch order - lower number is used first">Priority</label>
                <input type="number" step="1" min="1" :name="'source_priority[]'" x-model.number="row.priority" class="field">
              </div>
              <div class="sm:col-span-2">
                <label class="lbl">Target %</label>
                <div class="relative">
                  <input type="number" step="1" min="0" :name="'source_target_percent[]'" x-model.number="row.target_percent" class="field pr-7">
                  <span class="pointer-events-none absolute inset-y-0 right-2 flex items-center text-xs text-slate-400">%</span>
                </div>
              </div>
              <div class="sm:col-span-3" x-show="row.source_type === 'wind'">
                <label class="lbl">Turbine Product</label>
                <select :name="'source_wind_id[]'" x-model="row.wind_id" class="field">
                  <option value="">Select a turbine...</option>
                  <?php foreach ($winds as $w): ?>
                  <option value="<?= (int) $w['id'] ?>"><?= e($w['brand'] . ' ' . $w['model'] . ' (' . (int) $w['rated_watts'] . 'W)') ?></option>
                  <?php endforeach; ?>
                </select>
                <p class="mt-1 text-xs text-slate-400">Manage turbines on the Presets page.</p>
              </div>
              <div class="sm:col-span-2" x-show="row.source_type !== 'wind'">
                <label class="lbl">Price ($/unit)</label>
                <input type="number" step="0.01" min="0" :name="'source_price_usd[]'" x-model.number="row.price_usd" class="field">
              </div>
              <div class="sm:col-span-1 flex justify-end">
                <button type="button" @click="rows.length > 1 ? rows.splice(i, 1) : null"
                        class="rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600" title="Remove source">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                  </svg>
                </button>
              </div>
            </div>
            <p class="mt-2 text-xs text-slate-400" x-show="row.source_type === 'wind'">
              Simplified estimate: turbines needed = target daily kWh ÷ (turbine watts × capacity factor × 24 ÷ 1000),
              using the selected product's specs. Not a real wind-resource calculation - the capacity factor on the
              Presets page is a default, not a guarantee for your site.
            </p>
          </div>
        </template>
      </div>

      <div x-show="rows.length === 0" class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-3 text-sm text-slate-500">
        No generation sources configured - 100% of demand (if any) is drawn from the grid/line. This is normal for a
        <strong>storage-only asset</strong> (e.g. a central battery hub with no panels of its own).
      </div>

      <button type="button" @click="rows.push({source_type: 'other', label: '', target_percent: 0, priority: rows.length + 1, wind_id: '', price_usd: ''})"
              class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-blue-600 hover:text-blue-700">
        + Add another source
      </button>

      <div class="mt-4 flex items-center justify-between rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-3 text-sm">
        <span class="font-medium text-slate-600">Line (Grid)</span>
        <span class="font-semibold" :class="lineRemainder() < 0 ? 'text-emerald-600' : 'text-slate-700'">
          <span x-show="lineRemainder() >= 0">Backup: <span x-text="lineRemainder().toFixed(0)"></span>%</span>
          <span x-show="lineRemainder() < 0">Export surplus: <span x-text="Math.abs(lineRemainder()).toFixed(0)"></span>%</span>
        </span>
      </div>
    </div>
  </section>

  <!-- Section 3: System Losses & Load Assumptions -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">4. System Losses &amp; Load Assumptions</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">System Loss % (inverter + wiring)</label>
        <div class="relative"><input type="number" name="system_loss_pct" step="1" min="0" max="90" value="<?= e((string) $selLossPct) ?>" class="field pr-8"><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">%</span></div>
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Array Derate Factor</label>
        <div class="relative"><input type="number" name="derate_factor" step="1" min="1" max="100" value="<?= e((string) $selDeratePct) ?>" class="field pr-8"><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">%</span></div>
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Peak Continuous Load (W)</label>
        <input type="number" name="peak_load_w" step="1" min="1" value="<?= e((string) $selPeakLoad) ?>" class="field">
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Inverter Safety Factor</label>
        <input type="number" name="inverter_safety_factor" step="0.05" min="1" value="<?= e((string) $selInvSafety) ?>" class="field">
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Surge Multiplier</label>
        <input type="number" name="surge_multiplier" step="0.1" min="1" value="<?= e((string) $selSurgeMult) ?>" class="field">
      </div>
    </div>
  </section>

  <!-- Section 4 & 5: Solar Panel + Charge Controller share x-data so
       picking "None" for the panel can auto-hide/disable the controller,
       since a system with no panels needs no charge controller. -->
  <div x-data="{ panelId: <?= (int) $selPanel ?> }">

  <!-- Section 4: Solar Panel Selection -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">5. Solar Panel Selection</h2>
    <div class="p-5">
      <label class="mb-1 block text-sm font-medium text-slate-700">Panel</label>
      <select name="panel_id" class="field" x-model.number="panelId">
        <option value="0" <?= $selPanel === 0 ? 'selected' : '' ?>>None (storage-only asset, no panels)</option>
        <?php foreach ($panels as $p): ?>
        <option value="<?= (int) $p['id'] ?>" <?= $selPanel === (int) $p['id'] ? 'selected' : '' ?>>
          <?= e($p['brand'] . ' ' . $p['model'] . ' (' . $p['watts'] . 'W)') ?>
        </option>
        <?php endforeach; ?>
      </select>
      <p class="mt-1 text-xs text-slate-400">
        Manage the panel list on the Presets page. Choose <strong>None</strong> for a battery-only asset - e.g. a
        central storage hub in a microgrid that hosts no panels of its own.
      </p>
    </div>
  </section>

  <!-- Section 5: Charge Controller -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm" x-show="panelId !== 0">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">6. Charge Controller (MPPT)</h2>
    <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2">
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Controller / AIO Inverter</label>
        <select name="mppt_id" class="field" :disabled="panelId === 0">
          <?php foreach ($mppts as $m): ?>
          <option value="<?= (int) $m['id'] ?>" <?= $selMppt === (int) $m['id'] ? 'selected' : '' ?>>
            <?= e($m['brand'] . ' ' . $m['model'] . ' (' . $m['max_charge_current'] . 'A)') ?>
          </option>
          <?php endforeach; ?>
        </select>
        <p class="mt-1 text-xs text-slate-400">Manage the controller list on the Presets page.</p>
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">MPPT Safety Factor</label>
        <input type="number" name="mppt_safety_factor" step="0.05" min="1" value="<?= e((string) $selMpptSafety) ?>" class="field">
      </div>
    </div>
  </section>

  <div x-show="panelId === 0" class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500">
    No charge controller needed - this system has no panel selected (storage-only asset).
  </div>

  </div><!-- /panel+controller x-data -->

  <!-- Section 7: Backup Generator -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">7. Backup Generator</h2>
    <div class="p-5">
      <p class="mb-4 text-sm text-slate-500">
        Sized independently of the source mix above - a generator is standby power for when the grid ("Line") is
        unavailable (e.g. a hurricane outage), not part of day-to-day dispatch. Select "None" if you don't have one.
      </p>
      <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">Generator</label>
          <select name="generator_id" class="field">
            <option value="0" <?= $selGenerator === 0 ? 'selected' : '' ?>>None</option>
            <?php foreach ($generators as $g): ?>
            <option value="<?= (int) $g['id'] ?>" <?= $selGenerator === (int) $g['id'] ? 'selected' : '' ?>>
              <?= e($g['brand'] . ' ' . $g['model'] . ' (' . (int) $g['rated_watts'] . 'W, ' . $g['fuel_type'] . ')') ?>
            </option>
            <?php endforeach; ?>
          </select>
          <p class="mt-1 text-xs text-slate-400">Manage generators on the Presets page.</p>
        </div>
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">Desired Backup Runtime (hours)</label>
          <input type="number" name="generator_backup_hours" step="1" min="1" value="<?= e((string) $selGeneratorHours) ?>" class="field">
          <p class="mt-1 text-xs text-slate-400">How long the generator alone should be able to run if grid and battery reserves are both out.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Section 8: Electricity Pricing -->
  <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
    <h2 class="rounded-t-xl bg-slate-800 px-5 py-3 text-sm font-semibold text-white">8. Electricity Pricing</h2>
    <div class="p-5">
      <?php if ($priceIsLocked): ?>
      <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
        <p>
          Priced via microgrid <strong><?= e($systemMicrogrids[0]['name']) ?></strong>:
          <strong>$<?= number_format($selBuyPrice, 4) ?>/kWh</strong> buy, <strong>$<?= number_format($selSellPrice, 4) ?>/kWh</strong> sell.
        </p>
        <p class="mt-1 text-xs text-blue-700">
          A microgrid prices all of its members consistently. To change this system's rate, edit it on the
          <a href="<?= e(url('microgrid_edit.php?microgrid=' . $systemMicrogrids[0]['id'])) ?>" class="underline">microgrid's page</a>,
          or remove this system from the microgrid to price it independently.
        </p>
        <?php if (count($systemMicrogrids) > 1): ?>
        <p class="mt-1 text-xs text-blue-700">
          Note: this system is also in <?= count($systemMicrogrids) - 1 ?> other microgrid(s) - the oldest
          membership (<?= e($systemMicrogrids[0]['name']) ?>) is the one that governs pricing.
        </p>
        <?php endif; ?>
      </div>
      <?php else: ?>
      <p class="mb-4 text-sm text-slate-500">
        Used to translate the Line (Grid) import/export estimate on your Dashboard into a dollar figure.
        Buy and sell rates often differ (net-metering export credit is commonly lower than the retail rate).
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
      <?php endif; ?>
    </div>
  </section>

  <div class="sticky bottom-4 flex justify-end gap-3 rounded-xl border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
    <a href="<?= e(url('dashboard.php?system=' . $systemId)) ?>" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
    <button type="submit" class="rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Save &amp; Recalculate</button>
  </div>
</form>

<script>
  // Type-ahead combobox for the Location field (Section 2) - filters a
  // flat 250+-entry list client-side as the user types, instead of making
  // them scroll a long grouped <select>.
  function locationPicker(options, initialId, initialLabel) {
    return {
      options,
      query: initialLabel,
      open: false,
      selectedId: initialId,
      highlighted: -1,
      filtered() {
        const q = this.query.trim().toLowerCase();
        const matches = q === '' ? this.options : this.options.filter(o => o.search.includes(q));
        return matches.slice(0, 50); // cap the dropdown so it stays snappy
      },
      choose(loc) {
        this.selectedId = loc.id;
        this.query = loc.label;
        this.open = false;
        this.highlighted = -1;
      },
      chooseHighlighted() {
        const list = this.filtered();
        if (this.highlighted >= 0 && this.highlighted < list.length) {
          this.choose(list[this.highlighted]);
        }
      },
      highlightNext() {
        this.open = true;
        const max = this.filtered().length - 1;
        this.highlighted = Math.min(this.highlighted + 1, max);
      },
      highlightPrev() {
        this.highlighted = Math.max(this.highlighted - 1, 0);
      },
      closeAndResync() {
        this.open = false;
        // If the typed text doesn't match anything and nothing new was
        // clicked, snap the box back to whatever is actually selected
        // rather than leaving stray/ambiguous text in the field.
        const current = this.options.find(o => o.id === this.selectedId);
        if (current) this.query = current.label;
      },
    };
  }

  // Registered as a plain global function (not deferred) so it exists by
  // the time Alpine's deferred script evaluates x-data="energyMix(...)".
  function energyMix(initialRows) {
    // No fallback default here - the PHP side already decides whether an
    // empty list means "brand-new system" (pre-filled with Solar 100% by
    // PHP before this runs) or "intentionally zero sources" (a storage-only
    // / battery-only asset), so an empty array here is respected as-is.
    const clean = initialRows || [];
    return {
      rows: clean.map((r, i) => ({
        source_type: r.source_type || 'other',
        label: r.label || '',
        target_percent: r.target_percent === '' || r.target_percent === null ? 0 : Number(r.target_percent),
        priority: r.priority === '' || r.priority === null || r.priority === undefined ? (i + 1) : Number(r.priority),
        wind_id: r.wind_id === null || r.wind_id === undefined ? '' : String(r.wind_id),
        price_usd: r.price_usd === '' || r.price_usd === null ? '' : Number(r.price_usd),
      })),
      lineRemainder() {
        const total = this.rows.reduce((sum, r) => sum + (Number(r.target_percent) || 0), 0);
        return 100 - total;
      }
    };
  }
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

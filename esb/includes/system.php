<?php
/**
 * Systems: permanent/semi-permanent infrastructure (the "noun"). This is
 * what the app used to call a "project" before the 008 migration - a
 * single solar/battery/wind design with its own inputs & calculated
 * results. A System may have many Projects (units of work) performed on it
 * over its life - see includes/workproject.php for that, separate, concept.
 */

/**
 * Loads a system the current user owns, or null if it doesn't exist /
 * isn't theirs (never leaks existence of other users' systems).
 */
function get_owned_system(int $systemId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM systems WHERE id = ? AND user_id = ?');
    $stmt->execute([$systemId, $userId]);
    return $stmt->fetch() ?: null;
}

function list_user_systems(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM systems WHERE user_id = ? ORDER BY updated_at DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * The Real Estate a System is assigned to, or null (shouldn't normally
 * happen post-migration-010, since real_estate_id is NOT NULL, but guarded
 * defensively in case a row is ever mid-transition).
 */
function get_system_real_estate(array $system): ?array
{
    if (empty($system['real_estate_id'])) {
        return null;
    }
    return fetch_by_id('real_estate', (int) $system['real_estate_id']);
}

/**
 * The concatenated street address of the System's assigned Real Estate
 * ("123 Main St Unit 4, Rincón, PR 00677, United States"), or '' if the
 * Real Estate has no address fields set. Used as the bold card header and
 * in every dropdown across the app.
 */
function system_address_line(array $system): string
{
    $realEstate = get_system_real_estate($system);
    return $realEstate ? real_estate_address_line($realEstate) : '';
}

/**
 * The label used everywhere a System needs a single display string
 * (dropdowns, page titles): its Real Estate's address if one is set,
 * otherwise the System's own name as a fallback so a system with no
 * address yet is never shown blank.
 */
function system_display_label(array $system): string
{
    $address = system_address_line($system);
    return $address !== '' ? $address : $system['name'];
}

/** The Contact assigned to a System's Real Estate, or null if none is set. */
function get_system_contact(array $system): ?array
{
    $realEstate = get_system_real_estate($system);
    return $realEstate ? get_real_estate_contact($realEstate) : null;
}

/** Loads inputs + the four referenced preset rows for a system. */
function get_inputs_bundle(int $systemId): ?array
{
    $stmt = db()->prepare('SELECT * FROM inputs WHERE system_id = ?');
    $stmt->execute([$systemId]);
    $inputs = $stmt->fetch();
    if (!$inputs) {
        return null;
    }

    // panel_id / mppt_id are nullable - NULL means "None" was selected, i.e.
    // this is a storage-only ("battery-only") asset with no panels of its
    // own (see is_storage_only()).
    $panel = $inputs['panel_id'] !== null ? fetch_by_id('panel_db', (int) $inputs['panel_id']) : null;
    $mppt = $inputs['mppt_id'] !== null ? fetch_by_id('mppt_db', (int) $inputs['mppt_id']) : null;
    $battery = fetch_by_id('battery_db', (int) $inputs['battery_id']);
    $location = fetch_by_id('location_db', (int) $inputs['location_id']);

    return compact('inputs', 'panel', 'mppt', 'battery', 'location');
}

/**
 * True if this inputs row belongs to a storage-only ("battery-only") asset:
 * no solar panel selected (so, by extension, no charge controller either).
 * Typically a central battery hub in a microgrid that hosts no generation
 * of its own - other member systems supply the generation.
 */
function is_storage_only(array $inputs): bool
{
    return $inputs['panel_id'] === null;
}

/** A zeroed-out stand-in panel/mppt row so calculate_system() can run
 *  unconditionally even when a system has no panel/controller selected. */
function null_panel_stub(): array
{
    return ['watts' => 0, 'isc' => 0, 'length_in' => 0, 'width_in' => 0, 'price_usd' => 0];
}

function null_mppt_stub(): array
{
    return ['max_charge_current' => 0, 'price_usd' => 0,
        'max_pv_power_12v' => null, 'max_pv_power_24v' => null, 'max_pv_power_48v' => null];
}

function fetch_by_id(string $table, int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM {$table} WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Recalculates a system's sizing results from its current inputs and
 * upserts the snapshot into the `calculations` table. Returns the fresh
 * calculation array, or null if the system has no inputs yet.
 */
/**
 * Recalculates every System sitting on a given Real Estate. Called
 * whenever that property's Parts change (added/edited/deleted) so a
 * System's stored panel_layout - and everything downstream of panel count
 * (battery/MPPT/cost) - stays in sync without the user having to manually
 * re-open and re-save each System.
 */
function recalculate_systems_on_real_estate(int $realEstateId, int $userId): void
{
    foreach (get_real_estate_systems($realEstateId, $userId) as $system) {
        recalculate_system((int) $system['id']);
    }
}

function recalculate_system(int $systemId): ?array
{
    $bundle = get_inputs_bundle($systemId);
    // Battery bank + location are always required. Panel/MPPT are only
    // required when this system actually has a panel selected (i.e. it's
    // not a storage-only asset) - a NULL panel_id already means $bundle['panel']
    // is legitimately null, not a data problem, so only bail out if a panel
    // *was* selected but somehow failed to load (a dangling FK).
    if (!$bundle || !$bundle['battery'] || !$bundle['location']) {
        return null;
    }
    if ($bundle['inputs']['panel_id'] !== null && !$bundle['panel']) {
        return null;
    }
    if ($bundle['inputs']['mppt_id'] !== null && !$bundle['mppt']) {
        return null;
    }

    $sources = get_energy_sources($systemId);
    $bundle['inputs']['solar_target_percent'] = solar_target_percent($sources);

    $panel = $bundle['panel'] ?? null_panel_stub();
    $mppt = $bundle['mppt'] ?? null_mppt_stub();
    $system = fetch_by_id('systems', $systemId);
    $parts = $system ? list_real_estate_parts_unchecked((int) $system['real_estate_id']) : [];
    $calc = calculate_system($bundle['inputs'], $panel, $mppt, $bundle['battery'], $bundle['location'], $parts);

    $columns = [
        'daily_kwh_raw','daily_kwh_adjusted','daily_ah_demand',
        'array_w_needed','panel_count','array_w_actual','array_area_sqft','array_area_sqm','panel_layout_json',
        'bank_ah_needed','batteries_series','batteries_parallel','batteries_total',
        'bank_ah_actual','bank_kwh_actual','battery_exceeds_max','independent_banks_needed','parallel_per_bank',
        'inverter_cont_w','inverter_surge_w',
        'mppt_amp_power_method','mppt_amp_current_method','mppt_amp_recommended',
        'controllers_needed','panels_per_controller','watts_per_controller','amps_per_controller',
        'cost_panels','cost_controllers','cost_batteries','cost_total',
    ];

    $existing = db()->prepare('SELECT id FROM calculations WHERE system_id = ?');
    $existing->execute([$systemId]);
    $exists = (bool) $existing->fetch();

    if ($exists) {
        $set = implode(', ', array_map(fn($c) => "{$c} = :{$c}", $columns));
        $sql = "UPDATE calculations SET {$set} WHERE system_id = :system_id";
    } else {
        $cols = implode(', ', $columns);
        $placeholders = implode(', ', array_map(fn($c) => ":{$c}", $columns));
        $sql = "INSERT INTO calculations (system_id, {$cols}) VALUES (:system_id, {$placeholders})";
    }

    $params = ['system_id' => $systemId];
    foreach ($columns as $c) {
        $params[$c] = $calc[$c];
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    // touch the system's updated_at
    $touch = db()->prepare('UPDATE systems SET updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $touch->execute([$systemId]);

    return $calc;
}

/**
 * Batch-fetches panel_id for a set of systems (system_id => panel_id or
 * null), so a listing page can flag storage-only ("battery-only") systems
 * without loading each one's full inputs bundle. Systems with no inputs
 * row yet simply won't appear in the returned map.
 */
function get_systems_panel_ids(array $systemIds): array
{
    $systemIds = array_values(array_unique(array_map('intval', $systemIds)));
    if (empty($systemIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($systemIds), '?'));
    $stmt = db()->prepare("SELECT system_id, panel_id FROM inputs WHERE system_id IN ($placeholders)");
    $stmt->execute($systemIds);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int) $row['system_id']] = $row['panel_id'] !== null ? (int) $row['panel_id'] : null;
    }
    return $map;
}

function get_calculations(int $systemId): ?array
{
    $stmt = db()->prepare('SELECT * FROM calculations WHERE system_id = ?');
    $stmt->execute([$systemId]);
    return $stmt->fetch() ?: null;
}

/** All preset rows visible to a user: global (user_id NULL) + their own custom rows. */
function list_presets(string $table, int $userId): array
{
    $stmt = db()->prepare("SELECT * FROM {$table} WHERE user_id IS NULL OR user_id = ? ORDER BY (user_id IS NULL) DESC, brand, model");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function list_locations(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM location_db WHERE user_id IS NULL OR user_id = ? ORDER BY (user_id IS NULL) DESC, name');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * All energy_sources rows for a system, in dispatch-priority order.
 */
function get_energy_sources(int $systemId): array
{
    $stmt = db()->prepare('SELECT * FROM energy_sources WHERE system_id = ? ORDER BY priority, sort_order, id');
    $stmt->execute([$systemId]);
    return $stmt->fetchAll();
}

/**
 * Loads wind_db rows referenced by a set of energy_sources rows, as a
 * map of id => row, so calc functions don't need to query per-row.
 */
function get_wind_products_for_sources(array $sources): array
{
    $ids = array_filter(array_unique(array_column($sources, 'wind_id')));
    if (empty($ids)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT * FROM wind_db WHERE id IN ($placeholders)");
    $stmt->execute(array_values($ids));
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['id']] = $row;
    }
    return $map;
}

/**
 * Sum of every 'solar' row's target_percent. An empty set of sources now
 * means exactly what it says - 0% solar - which is the normal, intentional
 * state for a storage-only ("battery-only") system (see is_storage_only()).
 * New systems are always seeded with an explicit Solar 100% row by
 * create_default_system(), so this only returns 0 when a system was
 * deliberately saved with no generation sources at all.
 */
function solar_target_percent(array $sources): float
{
    if (empty($sources)) {
        return 0.0;
    }
    $total = 0.0;
    foreach ($sources as $s) {
        if ($s['source_type'] === 'solar') {
            $total += (float) $s['target_percent'];
        }
    }
    return $total;
}

/**
 * Replaces a system's entire energy source mix. Rows is a list of
 * associative arrays with keys: source_type, label, target_percent,
 * priority, wind_id, rated_watts, capacity_factor, price_usd.
 */
function save_energy_sources(int $systemId, array $rows): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM energy_sources WHERE system_id = ?');
    $del->execute([$systemId]);

    $stmt = $pdo->prepare('INSERT INTO energy_sources
        (system_id, source_type, label, target_percent, priority, wind_id, rated_watts, capacity_factor, price_usd, sort_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

    foreach (array_values($rows) as $i => $row) {
        $stmt->execute([
            $systemId,
            $row['source_type'],
            $row['label'] !== '' ? $row['label'] : null,
            $row['target_percent'],
            $row['priority'] ?? ($i + 1),
            $row['wind_id'] ?? null,
            $row['rated_watts'] !== null ? $row['rated_watts'] : null,
            $row['capacity_factor'] !== null ? $row['capacity_factor'] : null,
            $row['price_usd'] !== null ? $row['price_usd'] : null,
            $i,
        ]);
    }
}

/**
 * Everything needed to render a system's results in one call: bundle,
 * calculation snapshot, monthly breakdown, energy mix, and generator
 * status. Shared by dashboard.php (one system) and the Microgrids rollup
 * dashboard (many systems summed together), so both stay in sync with the
 * same logic instead of duplicating it.
 *
 * Returns null if the system has no inputs/calculations configured yet.
 */
function get_system_dashboard_data(int $systemId): ?array
{
    $bundle = get_inputs_bundle($systemId);
    $calc = get_calculations($systemId);
    if (!$bundle || !$calc) {
        return null;
    }

    $monthly = monthly_analysis($calc, $bundle['inputs'], $bundle['location']);
    $sources = get_energy_sources($systemId);
    $windProducts = get_wind_products_for_sources($sources);
    $typicalDailySolarKwh = ((float) $calc['array_w_actual'] * location_annual_avg_psh($bundle['location']) * (float) $bundle['inputs']['derate_factor']) / 1000.0;
    $mix = energy_mix_breakdown($sources, (float) $calc['daily_kwh_adjusted'], $typicalDailySolarKwh, $windProducts);
    $windCost = array_sum(array_column(array_filter($mix['rows'], fn($r) => $r['type'] === 'wind'), 'cost'));

    $generator = null;
    $generatorResult = null;
    if (!empty($bundle['inputs']['generator_id'])) {
        $generator = fetch_by_id('generator_db', (int) $bundle['inputs']['generator_id']);
        if ($generator) {
            $generatorResult = calculate_generator(
                $generator,
                (float) $calc['inverter_cont_w'],
                (float) $bundle['inputs']['generator_backup_hours']
            );
        }
    }

    $totalCost = (float) $calc['cost_total'] + $windCost + ($generatorResult['cost'] ?? 0.0);

    $gridFlow = monthly_grid_flow($monthly, $mix);
    $priceInfo = get_effective_price($systemId, $bundle['inputs']);
    $financials = apply_electricity_pricing($gridFlow, $priceInfo['buy'], $priceInfo['sell']);

    return compact('bundle', 'calc', 'monthly', 'sources', 'windProducts', 'mix', 'windCost',
        'generator', 'generatorResult', 'totalCost', 'gridFlow', 'priceInfo', 'financials');
}

/**
 * Which microgrids (if any) a system belongs to, oldest membership first.
 */
function get_system_microgrids(int $systemId): array
{
    $stmt = db()->prepare(
        'SELECT mg.* FROM microgrids mg
         JOIN microgrid_systems ms ON ms.microgrid_id = mg.id
         WHERE ms.system_id = ?
         ORDER BY ms.created_at ASC, mg.id ASC'
    );
    $stmt->execute([$systemId]);
    return $stmt->fetchAll();
}

/**
 * Decides whose electricity rate governs a system: if it belongs to a
 * microgrid, the grid's rate always wins (a grid should price
 * consistently for every member); otherwise the system prices itself.
 * If a system is somehow in more than one microgrid, the oldest
 * membership wins and the rest are noted so the UI can flag the overlap
 * rather than silently pick one.
 */
function get_effective_price(int $systemId, array $inputs): array
{
    $microgrids = get_system_microgrids($systemId);
    if (!empty($microgrids)) {
        $primary = $microgrids[0];
        return [
            'buy' => (float) $primary['buy_price_per_kwh'],
            'sell' => (float) $primary['sell_price_per_kwh'],
            'source' => 'microgrid',
            'microgrid' => $primary,
            'other_microgrids' => array_slice($microgrids, 1),
        ];
    }
    return [
        'buy' => (float) $inputs['buy_price_per_kwh'],
        'sell' => (float) $inputs['sell_price_per_kwh'],
        'source' => 'system',
        'microgrid' => null,
        'other_microgrids' => [],
    ];
}

/**
 * Names of microgrids a system would need to be removed from before it
 * can be deleted. Empty array = safe to delete.
 */
function system_delete_blockers(int $systemId): array
{
    return array_column(get_system_microgrids($systemId), 'name');
}

/**
 * All microgrids belonging to a user, with each one's member count.
 */
function list_user_microgrids(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT mg.*, COUNT(ms.system_id) AS member_count
         FROM microgrids mg
         LEFT JOIN microgrid_systems ms ON ms.microgrid_id = mg.id
         WHERE mg.user_id = ?
         GROUP BY mg.id
         ORDER BY mg.updated_at DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function get_owned_microgrid(int $microgridId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM microgrids WHERE id = ? AND user_id = ?');
    $stmt->execute([$microgridId, $userId]);
    return $stmt->fetch() ?: null;
}

function create_microgrid(int $userId, string $name): int
{
    $stmt = db()->prepare('INSERT INTO microgrids (user_id, name) VALUES (?, ?)');
    $stmt->execute([$userId, $name]);
    return (int) db()->lastInsertId();
}

/**
 * Member systems of a microgrid, in the same shape as list_user_systems()
 * (so templates can reuse the same rendering), ordered by system name.
 */
function get_microgrid_members(int $microgridId): array
{
    $stmt = db()->prepare(
        'SELECT s.* FROM systems s
         JOIN microgrid_systems ms ON ms.system_id = s.id
         WHERE ms.microgrid_id = ?
         ORDER BY s.name'
    );
    $stmt->execute([$microgridId]);
    return $stmt->fetchAll();
}

function get_microgrid_member_ids(int $microgridId): array
{
    $stmt = db()->prepare('SELECT system_id FROM microgrid_systems WHERE microgrid_id = ?');
    $stmt->execute([$microgridId]);
    return array_map('intval', array_column($stmt->fetchAll(), 'system_id'));
}

/**
 * Replaces a microgrid's entire membership list. Only systems the given
 * user actually owns are accepted - anything else is silently dropped, so
 * this can never be used to pull another user's system into your grid.
 */
function save_microgrid_members(int $microgridId, int $userId, array $systemIds): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM microgrid_systems WHERE microgrid_id = ?');
    $del->execute([$microgridId]);

    $ins = $pdo->prepare('INSERT INTO microgrid_systems (microgrid_id, system_id) VALUES (?, ?)');
    foreach (array_unique(array_map('intval', $systemIds)) as $systemId) {
        if ($systemId > 0 && get_owned_system($systemId, $userId)) {
            $ins->execute([$microgridId, $systemId]);
        }
    }

    $touch = $pdo->prepare('UPDATE microgrids SET updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $touch->execute([$microgridId]);
}

/**
 * Resolves what Real Estate a System create/update should point at: an
 * existing one (validated as $userId's own) if 'real_estate_id' is present
 * in $details, otherwise a brand-new one provisioned from any
 * address/contact_id fields present. Shared by create_default_system()
 * and update_system_details() so the "pick existing vs. make a new one"
 * logic only lives in one place.
 */
function resolve_real_estate_id(int $userId, array $details, string $fallbackName): int
{
    $realEstateId = !empty($details['real_estate_id']) ? (int) $details['real_estate_id'] : null;
    if ($realEstateId !== null && !get_owned_real_estate($realEstateId, $userId)) {
        $realEstateId = null;
    }
    if ($realEstateId === null) {
        $realEstateId = create_real_estate($userId, [
            'name' => $details['real_estate_name'] ?? $fallbackName,
            'street_number' => $details['street_number'] ?? '',
            'street_name' => $details['street_name'] ?? '',
            'unit' => $details['unit'] ?? '',
            'city' => $details['city'] ?? '',
            'state' => $details['state'] ?? '',
            'zip' => $details['zip'] ?? '',
            'country' => $details['country'] ?? '',
            'contact_id' => $details['contact_id'] ?? null,
        ]);
    }
    return $realEstateId;
}

/**
 * Creates a new System with sensible default inputs (first preset of
 * everything) so it immediately has calculated results, plus a starter
 * Solar 100% energy source row.
 *
 * Real Estate assignment: pass an existing 'real_estate_id' (validated
 * against $userId's own Real Estate) to attach this System to a property
 * that already exists. Otherwise, any address/contact_id fields present in
 * $details are used to auto-provision a brand-new Real Estate row for this
 * System - this keeps the "type an address, hit Create" quick-add flow on
 * systems.php working exactly as before, while still modeling the
 * System/Real Estate split correctly underneath.
 */
/** Validates a producer_rights/owner_type value against the enum, defaulting to 'real_estate'. */
function normalize_system_role(?string $value): string
{
    return $value === 'grid' ? 'grid' : 'real_estate';
}

function create_default_system(int $userId, string $name, array $details = []): int
{
    $pdo = db();
    $realEstateId = resolve_real_estate_id($userId, $details, $name);
    $producerRights = normalize_system_role($details['producer_rights'] ?? null);
    $ownerType = normalize_system_role($details['owner_type'] ?? null);

    $stmt = $pdo->prepare('INSERT INTO systems (user_id, name, real_estate_id, producer_rights, owner_type) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $name, $realEstateId, $producerRights, $ownerType]);
    $systemId = (int) $pdo->lastInsertId();

    $firstId = function (string $table): int {
        $row = db()->query("SELECT id FROM {$table} WHERE user_id IS NULL ORDER BY id LIMIT 1")->fetch();
        return (int) $row['id'];
    };

    $stmt = $pdo->prepare('INSERT INTO inputs
        (system_id, system_voltage, battery_id, dod_limit, days_autonomy,
         annual_kwh, location_id, system_loss_pct, derate_factor, peak_load_w,
         inverter_safety_factor, surge_multiplier, panel_id, mppt_id, mppt_safety_factor)
        VALUES (?, 48, ?, 0.80, 2.0, 10950, ?, 0.20, 0.80, 3000, 1.25, 2.0, ?, ?, 1.25)');
    $stmt->execute([
        $systemId,
        $firstId('battery_db'),
        $firstId('location_db'),
        $firstId('panel_db'),
        $firstId('mppt_db'),
    ]);

    save_energy_sources($systemId, [
        ['source_type' => 'solar', 'label' => 'Solar', 'target_percent' => 100, 'priority' => 1,
         'wind_id' => null, 'rated_watts' => null, 'capacity_factor' => null, 'price_usd' => null],
    ]);

    recalculate_system($systemId);
    return $systemId;
}

/**
 * Updates a System's name and Real Estate assignment (everything except
 * its engineering inputs, which live in the `inputs` table and are edited
 * on system_edit.php). Only the current owner's systems can be touched.
 *
 * Real Estate assignment: pass an existing 'real_estate_id' to (re)assign
 * this System to a property that already exists - this is the only way to
 * change an already-assigned property's own address/contact fields once a
 * System exists; do that on real_estate.php directly, not here. If no
 * valid real_estate_id is given, any address/contact_id fields present in
 * $details provision a brand-new Real Estate and assign the System to it
 * (leaving whatever it was previously assigned to untouched and still
 * usable by other Systems).
 */
function update_system_details(int $systemId, int $userId, array $details): bool
{
    if (!get_owned_system($systemId, $userId)) {
        return false;
    }
    $realEstateId = resolve_real_estate_id($userId, $details, $details['name']);
    $producerRights = normalize_system_role($details['producer_rights'] ?? null);
    $ownerType = normalize_system_role($details['owner_type'] ?? null);

    $stmt = db()->prepare('UPDATE systems SET name = :name, real_estate_id = :real_estate_id,
        producer_rights = :producer_rights, owner_type = :owner_type,
        updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([
        'id' => $systemId, 'name' => $details['name'], 'real_estate_id' => $realEstateId,
        'producer_rights' => $producerRights, 'owner_type' => $ownerType,
    ]);
    recalculate_system($systemId); // Real Estate (and its Parts) may have changed - keep panel_layout in sync
    return true;
}

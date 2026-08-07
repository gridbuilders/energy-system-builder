<?php
/**
 * Solar system sizing engine.
 *
 * This is a direct PHP port of the calculation logic from the reference
 * spreadsheet: energy demand -> array sizing -> battery bank sizing ->
 * inverter sizing -> MPPT/controller sizing -> hardware cost, plus a
 * monthly generation-vs-consumption breakdown for the dashboard chart.
 *
 * All functions are pure (inputs in, results out) so they're easy to
 * unit-test and don't care whether the data came from MySQL or SQLite.
 */

/**
 * Distributes the nameplate array watts required across a set of Real
 * Estate Parts, filling higher-efficiency parts first. A panel placed in a
 * part with efficiency_percent < 100 (e.g. a west-facing roof) only
 * contributes that fraction of its nameplate watts toward the target, so a
 * lower-efficiency part needs proportionally more panels - and more area -
 * to cover the same slice of demand. Any demand that still isn't covered
 * once every part's area is exhausted comes back as shortfall_w /
 * shortfall_panels, for the UI to flag in red.
 *
 * @param float $arrayWNeeded  Nameplate-equivalent watts required at 100% efficiency
 * @param float $panelWatts    Nameplate watts per panel
 * @param float $panelAreaSqft Physical footprint per panel
 * @param array $parts         Real Estate Parts, each with 'efficiency_percent' and 'max_area_sqft'
 */
function plan_panel_layout(float $arrayWNeeded, float $panelWatts, float $panelAreaSqft, array $parts): array
{
    usort($parts, fn($a, $b) => ((float) $b['efficiency_percent']) <=> ((float) $a['efficiency_percent']));

    $rows = [];
    $totalPanels = 0;
    $totalEffectiveW = 0.0;
    $remainingW = $arrayWNeeded;

    foreach ($parts as $part) {
        $efficiency = max(0.0, (float) $part['efficiency_percent']) / 100.0;
        $effectiveWattsPerPanel = $panelWatts * $efficiency;
        $maxPanelsByArea = $panelAreaSqft > 0 ? (int) floor(((float) $part['max_area_sqft']) / $panelAreaSqft) : 0;

        $panelsNeededHere = ($remainingW > 0 && $effectiveWattsPerPanel > 0)
            ? (int) ceil($remainingW / $effectiveWattsPerPanel) : 0;
        $panelsPlaced = max(0, min($maxPanelsByArea, $panelsNeededHere));
        $effectiveW = $panelsPlaced * $effectiveWattsPerPanel;

        $rows[] = [
            'part_id' => (int) $part['id'],
            'part_name' => $part['name'],
            'efficiency_percent' => (float) $part['efficiency_percent'],
            'max_area_sqft' => (float) $part['max_area_sqft'],
            'panels' => $panelsPlaced,
            'area_used_sqft' => $panelsPlaced * $panelAreaSqft,
            'effective_w' => $effectiveW,
        ];
        $totalPanels += $panelsPlaced;
        $totalEffectiveW += $effectiveW;
        $remainingW -= $effectiveW;
    }

    $shortfallW = max(0.0, $remainingW);
    return [
        'rows' => $rows,
        'total_panels' => $totalPanels,
        'total_effective_w' => $totalEffectiveW,
        'shortfall_w' => $shortfallW,
        'shortfall_panels' => $panelWatts > 0 ? (int) ceil($shortfallW / $panelWatts) : 0,
    ];
}

/**
 * @param array $inputs   Row from the `inputs` table (associative array)
 * @param array $panel    Row from `panel_db` for the selected panel
 * @param array $mppt     Row from `mppt_db` for the selected controller
 * @param array $battery  Row from `battery_db` for the selected battery
 * @param array $location Row from `location_db` for the selected location
 * @param array $parts    Real Estate Parts for the System's property, or []
 *                         to size a single undifferentiated 100%-efficiency
 *                         array (unchanged pre-Real-Estate-Parts behavior).
 * @return array Flat associative array matching the `calculations` table columns
 */
function calculate_system(array $inputs, array $panel, array $mppt, array $battery, array $location, array $parts = []): array
{
    $systemVoltage = (float) $inputs['system_voltage'];
    $annualKwh      = (float) $inputs['annual_kwh'];
    $lossPct        = (float) $inputs['system_loss_pct'];
    $derate         = (float) $inputs['derate_factor'];
    $daysAutonomy   = (float) $inputs['days_autonomy'];
    $dod            = (float) $inputs['dod_limit'];
    $peakLoad       = (float) $inputs['peak_load_w'];
    $invSafety      = (float) $inputs['inverter_safety_factor'];
    $surgeMult      = (float) $inputs['surge_multiplier'];
    $mpptSafety     = (float) $inputs['mppt_safety_factor'];

    $panelWatts   = (float) $panel['watts'];
    $panelIsc     = (float) $panel['isc'];
    $panelAreaSqft = ((float) $panel['length_in'] * (float) $panel['width_in']) / 144.0;
    $panelPrice   = isset($panel['price_usd']) ? (float) $panel['price_usd'] : 0.0;

    $batteryVoltage = (float) $battery['nominal_voltage'];
    $batteryAh      = (float) $battery['capacity_ah'];
    $batteryMaxParallel = isset($battery['max_parallel_units']) && $battery['max_parallel_units'] !== null
        ? (int) $battery['max_parallel_units'] : null;
    $batteryPrice = isset($battery['price_usd']) ? (float) $battery['price_usd'] : 0.0;

    $sizingMethod = $inputs['sizing_method'] ?? 'annual_average';
    $psh = design_psh($location, $sizingMethod);

    $mpptMaxAmp = (float) $mppt['max_charge_current'];
    $mpptPrice  = isset($mppt['price_usd']) ? (float) $mppt['price_usd'] : 0.0;
    $mpptMaxWattForVoltage = mppt_max_watt_for_voltage($mppt, $systemVoltage);

    // ---- 1. Energy demand ----
    $dailyKwhRaw = $annualKwh / 365.0;
    $dailyKwhAdjusted = $dailyKwhRaw / (1.0 - $lossPct);
    $dailyAhDemand = ($dailyKwhAdjusted * 1000.0) / $systemVoltage;

    // ---- 2. Solar array sizing ----
    // Only the portion of demand assigned to solar in the energy source mix
    // needs to be covered by the array - default 100% if no mix is set,
    // which keeps old systems (created before this feature existed)
    // behaving exactly as before.
    $solarTargetFraction = (isset($inputs['solar_target_percent']) ? (float) $inputs['solar_target_percent'] : 100.0) / 100.0;
    $arrayWNeeded = $psh > 0 ? ($dailyKwhAdjusted * 1000.0 * $solarTargetFraction) / $psh : 0.0;

    $panelLayout = null;
    if (!empty($parts) && $panelWatts > 0) {
        $panelLayout = plan_panel_layout($arrayWNeeded, $panelWatts, $panelAreaSqft, $parts);
        $panelCount = $panelLayout['total_panels'];
    } else {
        $panelCount = $panelWatts > 0 ? (int) ceil($arrayWNeeded / $panelWatts) : 0;
    }
    $arrayWActual = $panelCount * $panelWatts;
    $arrayAreaSqft = $panelCount * $panelAreaSqft;
    $arrayAreaSqm = $arrayAreaSqft * 0.092903;

    // ---- 3. Battery bank sizing ----
    $bankAhNeeded = $dod > 0 ? ($dailyAhDemand * $daysAutonomy) / $dod : 0.0;
    $batteriesSeries = max(1, (int) round($systemVoltage / $batteryVoltage));
    $batteriesParallel = $batteryAh > 0 ? (int) ceil($bankAhNeeded / $batteryAh) : 0;
    $batteriesTotal = $batteriesSeries * $batteriesParallel;
    $bankAhActual = $batteriesParallel * $batteryAh;
    $bankKwhActual = ($bankAhActual * $systemVoltage) / 1000.0;

    $exceedsMax = $batteryMaxParallel !== null && $batteriesParallel > $batteryMaxParallel;
    $independentBanksNeeded = $exceedsMax ? (int) ceil($batteriesParallel / $batteryMaxParallel) : 1;
    $parallelPerBank = $independentBanksNeeded > 0 ? (int) ceil($batteriesParallel / $independentBanksNeeded) : $batteriesParallel;

    // ---- 4. Inverter sizing ----
    $inverterContW = $peakLoad * $invSafety;
    $inverterSurgeW = $inverterContW * $surgeMult;

    // ---- 5. MPPT sizing (two methods, take the larger) ----
    $mpptAmpPowerMethod = $systemVoltage > 0 ? ($arrayWActual / $systemVoltage) * $mpptSafety : 0.0;
    $arrayIscTotal = $panelCount * $panelIsc;
    $mpptAmpCurrentMethod = $arrayIscTotal * $mpptSafety;
    $mpptAmpRecommended = max($mpptAmpPowerMethod, $mpptAmpCurrentMethod);

    // ---- 6. Multi-controller planning (current limit AND wattage limit) ----
    $controllersByAmp = $mpptMaxAmp > 0 ? (int) ceil($mpptAmpRecommended / $mpptMaxAmp) : 1;
    $controllersByWatt = $mpptMaxWattForVoltage !== null && $mpptMaxWattForVoltage > 0
        ? (int) ceil($arrayWActual / $mpptMaxWattForVoltage) : 1;
    $controllersNeeded = max(1, $controllersByAmp, $controllersByWatt);
    $panelsPerController = $controllersNeeded > 0 ? (int) ceil($panelCount / $controllersNeeded) : $panelCount;
    $wattsPerController = $controllersNeeded > 0 ? $arrayWActual / $controllersNeeded : $arrayWActual;
    $ampsPerController = $controllersNeeded > 0 ? $mpptAmpRecommended / $controllersNeeded : $mpptAmpRecommended;

    // ---- 7. Hardware cost ----
    $costPanels = $panelCount * $panelPrice;
    $costControllers = $controllersNeeded * $mpptPrice;
    $costBatteries = $batteriesTotal * $batteryPrice;
    $costTotal = $costPanels + $costControllers + $costBatteries;

    return [
        'daily_kwh_raw' => $dailyKwhRaw,
        'daily_kwh_adjusted' => $dailyKwhAdjusted,
        'daily_ah_demand' => $dailyAhDemand,

        'array_w_needed' => $arrayWNeeded,
        'panel_count' => $panelCount,
        'array_w_actual' => $arrayWActual,
        'array_area_sqft' => $arrayAreaSqft,
        'array_area_sqm' => $arrayAreaSqm,
        'panel_layout_json' => $panelLayout !== null ? json_encode($panelLayout) : null,

        'bank_ah_needed' => $bankAhNeeded,
        'batteries_series' => $batteriesSeries,
        'batteries_parallel' => $batteriesParallel,
        'batteries_total' => $batteriesTotal,
        'bank_ah_actual' => $bankAhActual,
        'bank_kwh_actual' => $bankKwhActual,
        'battery_exceeds_max' => $exceedsMax ? 1 : 0,
        'independent_banks_needed' => $independentBanksNeeded,
        'parallel_per_bank' => $parallelPerBank,

        'inverter_cont_w' => $inverterContW,
        'inverter_surge_w' => $inverterSurgeW,

        'mppt_amp_power_method' => $mpptAmpPowerMethod,
        'mppt_amp_current_method' => $mpptAmpCurrentMethod,
        'mppt_amp_recommended' => $mpptAmpRecommended,
        'controllers_needed' => $controllersNeeded,
        'panels_per_controller' => $panelsPerController,
        'watts_per_controller' => $wattsPerController,
        'amps_per_controller' => $ampsPerController,

        'cost_panels' => $costPanels,
        'cost_controllers' => $costControllers,
        'cost_batteries' => $costBatteries,
        'cost_total' => $costTotal,

        // Not stored in the DB, but handy for the dashboard to display
        // without a second query:
        '_psh' => $psh,
        '_battery_max_parallel' => $batteryMaxParallel,
        '_mppt_max_watt_for_voltage' => $mpptMaxWattForVoltage,
    ];
}

function location_annual_avg_psh(array $location): float
{
    $months = ['psh_jan','psh_feb','psh_mar','psh_apr','psh_may','psh_jun',
               'psh_jul','psh_aug','psh_sep','psh_oct','psh_nov','psh_dec'];
    $sum = 0.0;
    foreach ($months as $m) {
        $sum += (float) $location[$m];
    }
    return $sum / count($months);
}

function location_worst_month_psh(array $location): float
{
    $months = ['psh_jan','psh_feb','psh_mar','psh_apr','psh_may','psh_jun',
               'psh_jul','psh_aug','psh_sep','psh_oct','psh_nov','psh_dec'];
    $values = array_map(fn($m) => (float) $location[$m], $months);
    return min($values);
}

/**
 * Which PSH value to size the array against, based on the system's
 * chosen design basis:
 *  - 'annual_average' (default): sizes to the year-round average. Cheaper,
 *    but any below-average month (usually winter) will run a deficit.
 *  - 'worst_month': sizes to the lowest-PSH month, so every month is
 *    covered. Larger/costlier array, with surplus generation most months.
 */
function design_psh(array $location, string $method): float
{
    return $method === 'worst_month'
        ? location_worst_month_psh($location)
        : location_annual_avg_psh($location);
}

/**
 * Picks the max PV wattage column on the mppt row that matches the given
 * bank voltage (12/24/48). Returns null if that controller doesn't
 * support this bank voltage at all.
 */
function mppt_max_watt_for_voltage(array $mppt, float $systemVoltage): ?float
{
    $col = match ((int) $systemVoltage) {
        12 => 'max_pv_power_12v',
        24 => 'max_pv_power_24v',
        48 => 'max_pv_power_48v',
        default => null,
    };
    if ($col === null || !isset($mppt[$col]) || $mppt[$col] === null || $mppt[$col] === '') {
        return null;
    }
    return (float) $mppt[$col];
}

/**
 * Sizes a wind source row against its own slice of daily demand.
 *
 * This is a deliberately simple model - rated turbine output x an assumed
 * capacity factor - NOT a real wind-resource calculation (that needs
 * site-specific average wind speed and a turbine power curve, which this
 * tool doesn't have data for). Treat the result as a rough planning
 * estimate and get a real capacity factor for your site before buying
 * hardware, the same way the location PSH data is illustrative.
 *
 * @param array $source        Row from `energy_sources` (source_type = 'wind')
 * @param float $dailyKwhAdjusted  Loss-adjusted daily demand (kWh)
 * @param array|null $windProduct  Row from `wind_db` if the source links to
 *              one via wind_id - takes priority over the source row's own
 *              legacy rated_watts/capacity_factor/price_usd fields.
 */
function calculate_wind_source(array $source, float $dailyKwhAdjusted, ?array $windProduct = null): array
{
    $targetPercent = (float) $source['target_percent'];

    if ($windProduct) {
        $ratedWatts = (float) $windProduct['rated_watts'];
        $capacityFactor = (float) $windProduct['capacity_factor'];
        $price = (float) ($windProduct['price_usd'] ?? 0);
        $label = $source['label'] ?: ($windProduct['brand'] . ' ' . $windProduct['model']);
    } else {
        $ratedWatts = (float) ($source['rated_watts'] ?? 0);
        $capacityFactor = (float) ($source['capacity_factor'] ?? 0);
        $price = (float) ($source['price_usd'] ?? 0);
        $label = $source['label'] ?: 'Wind';
    }

    $targetDailyKwh = $dailyKwhAdjusted * ($targetPercent / 100.0);
    $perTurbineDailyKwh = ($ratedWatts * $capacityFactor * 24.0) / 1000.0;
    $turbinesNeeded = $perTurbineDailyKwh > 0 ? (int) ceil($targetDailyKwh / $perTurbineDailyKwh) : 0;
    $actualDailyKwh = $turbinesNeeded * $perTurbineDailyKwh;
    $cost = $turbinesNeeded * $price;

    return [
        'label' => $label,
        'target_percent' => $targetPercent,
        'target_daily_kwh' => $targetDailyKwh,
        'per_turbine_daily_kwh' => $perTurbineDailyKwh,
        'turbines_needed' => $turbinesNeeded,
        'actual_daily_kwh' => $actualDailyKwh,
        'cost' => $cost,
    ];
}

/**
 * Sizes a backup generator against the desired outage runtime. Unlike
 * solar/wind/other, a generator isn't part of the day-to-day percentage
 * mix - it's a standby asset that only matters when the grid ("Line") is
 * down, e.g. during a hurricane. This just checks whether the selected
 * unit covers your peak continuous load and estimates fuel burn for the
 * requested backup window.
 *
 * @param array $generator Row from `generator_db`
 * @param float $requiredContinuousW  Continuous watts the generator must
 *              cover (typically the same sized load as the inverter)
 * @param float $backupHours  Desired runtime on generator power alone
 */
function calculate_generator(array $generator, float $requiredContinuousW, float $backupHours): array
{
    $ratedWatts = (float) $generator['rated_watts'];
    $surgeWatts = $generator['surge_watts'] !== null ? (float) $generator['surge_watts'] : $ratedWatts;
    $burnGph = $generator['fuel_burn_gph'] !== null ? (float) $generator['fuel_burn_gph'] : null;

    $coversLoad = $ratedWatts >= $requiredContinuousW;
    $fuelNeededGallons = $burnGph !== null ? $burnGph * $backupHours : null;

    return [
        'label' => $generator['brand'] . ' ' . $generator['model'],
        'rated_watts' => $ratedWatts,
        'surge_watts' => $surgeWatts,
        'covers_load' => $coversLoad,
        'required_continuous_w' => $requiredContinuousW,
        'backup_hours' => $backupHours,
        'fuel_needed_gallons' => $fuelNeededGallons,
        'fuel_type' => $generator['fuel_type'],
        'cost' => (float) ($generator['price_usd'] ?? 0),
    ];
}

/**
 * Builds the full energy-mix breakdown for a system: every configured
 * source's target % and estimated daily kWh, plus the grid/line row -
 * which is always the remainder, never stored as its own row. A positive
 * line percent means the grid fills a shortfall (backup/import); a
 * negative one means the other sources overshoot 100% of demand and the
 * surplus is available to export to the grid (net-metering credit/income).
 * Rows are returned in dispatch-priority order (lowest priority number
 * first), with Line always last since it's the fallback/remainder.
 *
 * @param array $sources All `energy_sources` rows for the system
 * @param float $dailyKwhAdjusted Loss-adjusted daily demand (kWh)
 * @param float $solarActualDailyKwh What the sized solar array actually
 *              produces per day at the design PSH (from calculate_system())
 * @param array $windProducts Map of wind_db id => row, for sources with a wind_id
 */
function energy_mix_breakdown(array $sources, float $dailyKwhAdjusted, float $solarActualDailyKwh, array $windProducts = []): array
{
    usort($sources, fn($a, $b) => ((int) $a['priority']) <=> ((int) $b['priority']));

    $rows = [];
    $totalTargetPercent = 0.0;

    foreach ($sources as $source) {
        $totalTargetPercent += (float) $source['target_percent'];

        if ($source['source_type'] === 'solar') {
            $rows[] = [
                'type' => 'solar',
                'label' => $source['label'] ?: 'Solar',
                'priority' => (int) $source['priority'],
                'target_percent' => (float) $source['target_percent'],
                'estimated_daily_kwh' => $solarActualDailyKwh,
            ];
        } elseif ($source['source_type'] === 'wind') {
            $windProduct = $source['wind_id'] ? ($windProducts[$source['wind_id']] ?? null) : null;
            $wind = calculate_wind_source($source, $dailyKwhAdjusted, $windProduct);
            $rows[] = [
                'type' => 'wind',
                'label' => $wind['label'],
                'priority' => (int) $source['priority'],
                'target_percent' => $wind['target_percent'],
                'estimated_daily_kwh' => $wind['actual_daily_kwh'],
                'turbines_needed' => $wind['turbines_needed'],
                'cost' => $wind['cost'],
            ];
        } else {
            $rows[] = [
                'type' => 'other',
                'label' => $source['label'] ?: 'Other',
                'priority' => (int) $source['priority'],
                'target_percent' => (float) $source['target_percent'],
                'estimated_daily_kwh' => $dailyKwhAdjusted * ((float) $source['target_percent'] / 100.0),
            ];
        }
    }

    $linePercent = 100.0 - $totalTargetPercent;
    $rows[] = [
        'type' => 'line',
        'label' => $linePercent >= 0 ? 'Line (Grid) - Backup' : 'Line (Grid) - Export Surplus',
        'priority' => PHP_INT_MAX,
        'target_percent' => $linePercent,
        'estimated_daily_kwh' => $dailyKwhAdjusted * ($linePercent / 100.0),
    ];

    return [
        'rows' => $rows,
        'total_target_percent' => $totalTargetPercent,
        'line_percent' => $linePercent,
        'is_exporting' => $linePercent < 0,
    ];
}
/**
 * Builds the 12-row monthly generation-vs-consumption table used by the
 * dashboard chart. Derived from the calculation snapshot + location +
 * inputs rather than stored, since it's cheap and always stays in sync.
 */
function monthly_analysis(array $calc, array $inputs, array $location): array
{
    $monthCols = ['psh_jan','psh_feb','psh_mar','psh_apr','psh_may','psh_jun',
                  'psh_jul','psh_aug','psh_sep','psh_oct','psh_nov','psh_dec'];
    $derate = (float) $inputs['derate_factor'];
    $arrayWActual = (float) $calc['array_w_actual'];
    $dailyKwhRaw = (float) $calc['daily_kwh_raw'];

    $rows = [];
    foreach ($monthCols as $i => $col) {
        $psh = (float) $location[$col];
        $days = DAYS_IN_MONTH[$i];
        $generation = ($arrayWActual * $psh * $days * $derate) / 1000.0;
        $consumption = $dailyKwhRaw * $days;
        $rows[] = [
            'month' => MONTH_NAMES[$i],
            'psh' => $psh,
            'days' => $days,
            'generation_kwh' => $generation,
            'consumption_kwh' => $consumption,
            'net_kwh' => $generation - $consumption,
        ];
    }
    return $rows;
}

/**
 * Converts the monthly solar-vs-consumption table into physical grid
 * import/export kWh per month - i.e. what actually has to come from (or
 * go to) the Line, after accounting for solar AND any wind/other sources
 * in the energy mix. This is deliberately price-independent: it's a
 * physical quantity, not a dollar figure, so it stays valid regardless of
 * whose electricity rate eventually gets applied to it (see
 * apply_electricity_pricing() - kept separate so a microgrid can price a
 * combined multi-system total at its own uniform rate).
 *
 * Wind/other sources don't have monthly resource data (see
 * calculate_wind_source()'s caveat), so their contribution is spread
 * evenly across the year as a flat daily estimate - solar is the only
 * source with real month-to-month variation in this model.
 *
 * @param array $monthlyRows Output of monthly_analysis()
 * @param array $mix Output of energy_mix_breakdown()
 */
function monthly_grid_flow(array $monthlyRows, array $mix): array
{
    $nonSolarDailyKwh = 0.0;
    foreach ($mix['rows'] as $row) {
        if ($row['type'] === 'wind' || $row['type'] === 'other') {
            $nonSolarDailyKwh += $row['estimated_daily_kwh'];
        }
    }

    $rows = [];
    foreach ($monthlyRows as $i => $m) {
        $days = DAYS_IN_MONTH[$i];
        $nonGridKwh = $m['generation_kwh'] + ($nonSolarDailyKwh * $days);
        $netKwh = $nonGridKwh - $m['consumption_kwh'];
        $rows[] = [
            'month' => $m['month'],
            'grid_import_kwh' => $netKwh < 0 ? -$netKwh : 0.0,
            'grid_export_kwh' => $netKwh > 0 ? $netKwh : 0.0,
        ];
    }
    return $rows;
}

/**
 * Applies a buy/sell $/kWh rate to a set of monthly grid-flow rows (from
 * monthly_grid_flow(), or summed across several systems for a
 * microgrid) and returns per-month cost/income/net plus annual totals.
 */
function apply_electricity_pricing(array $gridFlowRows, float $buyPrice, float $sellPrice): array
{
    $rows = [];
    $annualCost = 0.0;
    $annualIncome = 0.0;

    foreach ($gridFlowRows as $row) {
        $cost = $row['grid_import_kwh'] * $buyPrice;
        $income = $row['grid_export_kwh'] * $sellPrice;
        $annualCost += $cost;
        $annualIncome += $income;
        $rows[] = [
            'month' => $row['month'],
            'grid_import_kwh' => $row['grid_import_kwh'],
            'grid_export_kwh' => $row['grid_export_kwh'],
            'cost' => $cost,
            'income' => $income,
            'net' => $income - $cost,
        ];
    }

    return [
        'rows' => $rows,
        'annual_cost' => $annualCost,
        'annual_income' => $annualIncome,
        'annual_net' => $annualIncome - $annualCost,
    ];
}

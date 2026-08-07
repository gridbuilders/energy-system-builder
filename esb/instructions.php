<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$pageTitle = 'Instructions';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mx-auto max-w-3xl space-y-8">

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-2 text-lg font-semibold text-slate-900">What this tool does</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      <?= e(APP_NAME) ?> sizes an off-grid or hybrid solar power system: how many panels, how many batteries,
      what inverter and charge controller rating you need, and a rough hardware cost - based on your electricity
      usage, location, and the specific equipment you plan to use.
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Getting started</h2>
    <ol class="list-decimal space-y-3 pl-5 text-sm leading-relaxed text-slate-600">
      <li><strong>Create a system.</strong> Each System is an independent infrastructure design. Go to
        <a href="<?= e(url('systems.php')) ?>" class="text-blue-600 hover:underline">Systems</a> and click "New System".</li>
      <li><strong>Fill in the inputs.</strong> Open "Edit Inputs" and work through the five sections: battery bank
        configuration, location & consumption, system losses & load assumptions, panel selection, and charge
        controller selection. Every dropdown pulls from the shared preset databases.</li>
      <li><strong>Save & recalculate.</strong> Submitting the form re-runs the full sizing engine and takes you to
        the Dashboard.</li>
      <li><strong>Read the Dashboard.</strong> Summary cards show panel count, roof area, battery bank size and
        wiring configuration, inverter rating, MPPT sizing, and estimated hardware cost. The chart shows solar
        generation vs. consumption for every month, so you can spot seasonal shortfalls.</li>
    </ol>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Understanding the key numbers</h2>
    <dl class="space-y-3 text-sm text-slate-600">
      <div><dt class="font-medium text-slate-800">Energy Source Mix</dt>
        <dd>On the Inputs form you can list multiple energy sources and give each a target percentage of daily
        demand - e.g. Solar 80% / Wind 20%, or Solar 120% to intentionally oversize and export surplus. The array
        (and, for Wind, turbine count) is sized to whatever percent you assign - not automatically 100%. Anything
        left uncovered, or any surplus over 100%, is automatically handled by "Line (Grid)," shown as a read-only
        row on the Dashboard: a positive percent means the grid backs up the shortfall, a negative one means you
        have surplus available to export for net-metering credit. Wind sizing here is a simplified estimate (rated
        turbine watts x an assumed capacity factor) - get a real site-specific capacity factor before buying
        turbines, the same way you'd verify PSH data for solar.</dd></div>
      <div><dt class="font-medium text-slate-800">Energy Source Mix</dt>
        <dd>On the Inputs form you can list multiple energy sources and give each a target percentage of daily
        demand - e.g. Solar 80% / Wind 20%, or Solar 120% to intentionally oversize and export surplus. The array
        (and, for Wind, turbine count) is sized to whatever percent you assign - not automatically 100%. Anything
        left uncovered, or any surplus over 100%, is automatically handled by "Line (Grid)," shown as a read-only
        row on the Dashboard: a positive percent means the grid backs up the shortfall, a negative one means you
        have surplus available to export for net-metering credit. Pick a specific turbine model from the Wind
        Turbine Product dropdown (managed on Presets) rather than typing specs by hand - the capacity factor listed
        there is a default assumption, not a site-specific guarantee.</dd></div>
      <div><dt class="font-medium text-slate-800">Dispatch Priority</dt>
        <dd>Each source has a Priority number (lower = used first) - set it on the Inputs form and the Dashboard's
        Energy Source Mix table reorders to match. This documents your intended order of operations (e.g. Solar and
        Wind before Grid); the tool doesn't run an hour-by-hour dispatch simulation, so treat this as planning
        guidance rather than a live control system.</dd></div>
      <div><dt class="font-medium text-slate-800">Backup Generator</dt>
        <dd>Separate from the day-to-day source mix - a generator is standby power for when the grid is down (a
        hurricane outage, for example). Pick a unit and a desired backup runtime on the Inputs form; the Dashboard
        checks whether its continuous rating covers your sized peak load and estimates fuel burn for that runtime
        window from the unit's approximate gallons-per-hour rating.</dd></div>
      <div><dt class="font-medium text-slate-800">Array Sizing Basis</dt>
        <dd>By default the array is sized to your location's <em>annual average</em> Peak Sun Hours - cheaper, but
        any below-average month (usually winter) can run a generation deficit even though the year nets out fine.
        Switch this to "Worst Month" on the Inputs form to size the array against your single lowest-sun month
        instead, guaranteeing every month is covered - at the cost of a larger array and surplus generation the
        rest of the year. The Dashboard's monthly chart is the fastest way to see whether any months are currently
        running a deficit.</dd></div>
      <div><dt class="font-medium text-slate-800">Depth of Discharge (DoD)</dt>
        <dd>How much of the battery's capacity you're allowed to use. Lead-acid batteries are usually limited to
        ~50% for longevity; LiFePO4 batteries can typically go to 80-100%. Set this to match your selected battery -
        leaving it at a stale default is the most common source of an oversized (or undersized) battery bank.</dd></div>
      <div><dt class="font-medium text-slate-800">Max Parallel Units</dt>
        <dd>Manufacturers cap how many battery units can be wired in parallel due to busbar current limits and BMS
        balancing - it's a real electrical limit, not a suggestion. If your design exceeds it, the Dashboard tells
        you how many independent battery banks to split into.</dd></div>
      <div><dt class="font-medium text-slate-800">Controllers Needed</dt>
        <dd>A single charge controller has both a maximum amp rating and a maximum PV wattage rating. This tool
        checks both and tells you how many controllers - and how to split your panels between them - you actually
        need.</dd></div>
    </dl>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Microgrids</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      A <a href="<?= e(url('microgrids.php')) ?>" class="text-blue-600 hover:underline">Microgrid</a> is a named
      rollup of your existing systems - useful for reporting on several independent sites as one portfolio (e.g.
      "all of our community's cabins combined"). Create one, then use "Manage Systems" to check which of your
      systems belong to it. Systems are completely unaffected by this - they keep their own hardware and their
      own Dashboard exactly as before; a microgrid just adds their numbers together (combined panels, batteries,
      cost, and a combined monthly generation-vs-consumption chart).
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      Important: this is a portfolio total, not a simulation of a physically interconnected power system. It
      doesn't model power actually flowing between sites - if you need that, treat this as a starting point for a
      conversation with an engineer, not a substitute for one.
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      On <a href="<?= e(url('systems.php')) ?>" class="text-blue-600 hover:underline">Systems</a>, any system
      that's in a microgrid shows a badge with the microgrid's name (click it to jump to that microgrid's
      dashboard), and a filter dropdown lets you narrow the list to one microgrid or to systems not in any
      microgrid. A system can't be deleted while it's still a member of a microgrid - remove it there first (its
      delete button becomes a lock icon as a reminder).
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Real Estate, Systems, and Projects</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      <strong>Real Estate</strong> is the fixed physical property - its address and assigned Contact live here, and
      stay here even if the System built on it changes. A <strong>System</strong> is the infrastructure itself - a
      permanent (or semi-permanent) solar/battery/wind design assigned to a Real Estate, with its own name and
      engineering inputs. More than one System can share the same Real Estate (e.g. rooftop panels plus a
      separately-sited battery hub). A <strong>Project</strong> is a unit of <em>work</em> performed on a System over
      time - an install, an expansion, a maintenance visit - with its own dates, manager, status, actions, and
      materials. One System can have many Projects across its life.
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      Creating a System from the Systems page auto-creates a matching Real Estate from the address you type in,
      unless you pick an existing property from the dropdown instead. Manage properties directly - rename them,
      edit their address, reassign their Contact - on the
      <a href="<?= e(url('real_estate.php')) ?>" class="text-blue-600 hover:underline">Real Estate</a> page. A Real
      Estate can't be deleted while a System is still assigned to it. Each Real Estate can also be split into
      <strong>Parts</strong> (roof faces, carports) with their own max area and an efficiency % relative to full
      south-facing performance - the sizing engine fills higher-efficiency Parts first and flags in red if there
      isn't enough combined area to fit the array.
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      For microgrid members, a Real Estate also carries a <strong>Grid Role</strong> (consumer/producer/both), a
      usage/production share (% of the microgrid's total), and a usage priority (1-4). Per-System, <strong>Grid
      Participation</strong> settings on the System's edit page control who owns the hardware and who gets first use
      of that System's production - edit those on the System itself since one property can host Systems with
      different ownership or dispatch.
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Project Management</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      The <a href="<?= e(url('projects.php')) ?>" class="text-blue-600 hover:underline">Projects</a> page tracks
      work performed on your Systems. Each project picks a target System, has start/expected-completion/end dates,
      a manager's name/email/phone, a status (Backlog, In Progress, Completed), and its own checklist of Actions and
      list of Materials (with quantity and unit cost, rolled up into a materials subtotal). Filter the list by
      status, System, manager, or date range.
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Contacts</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      The <a href="<?= e(url('contacts.php')) ?>" class="text-blue-600 hover:underline">Contacts</a> page is a
      searchable registry of people you work with - owners, decision-makers, tenants. A Contact is its own
      independent record (available to every account tier) and can be assigned to one or more Systems from a
      System's edit panel on the Systems page. Deleting a Contact doesn't delete the Systems it was assigned to -
      they simply become unassigned.
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Commercial tier: Payments</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      <?= e(APP_NAME) ?> has two account tiers, set on
      <a href="<?= e(url('account_settings.php')) ?>" class="text-blue-600 hover:underline">Account Settings</a>.
      <strong>Standard</strong> is the free/community version. <strong>Commercial</strong> additionally unlocks
      <strong>Payments</strong> - connect a PayPal vendor account (Client ID/Secret/Mode) on the Payments page,
      track each project's payment method/status/amounts, and take a customer-facing, tablet-handoff payment on the
      project's payment screen. Every PayPal request/response is logged for auditing.
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      Commercial-only pages are hidden from the navigation for standard accounts, and reject direct access too - the
      gating isn't just cosmetic.
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Electricity Pricing &amp; Grid Cost</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      Set a buy price (grid import, $/kWh) and sell price (grid export, $/kWh) so the Line (Grid) estimate on your
      Dashboard can be turned into a dollar figure - net-metering export credit is often lower than the retail
      rate you pay, so the two are tracked separately.
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      A standalone system (not in any microgrid) sets its own rate on the Inputs form. A system that belongs to
      a microgrid is priced by that microgrid instead - a grid should buy and sell at one consistent rate across
      all its member sites, so the system's own rate fields lock and show a note pointing at the microgrid. Set
      or change the rate on the microgrid's "Manage" page; it applies to every member at once.
    </p>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">
      The Dashboard's "Line (Grid) Cost &amp; Income" chart shows monthly and annual grid cost, income, and net -
      derived from the same import/export estimate as the Energy Source Mix table, not a metered/actual bill. On a
      microgrid's dashboard, each member's own import/export kWh is summed first and then priced once at the
      microgrid's rate - not at each member's individual rate, even if a member happens to also have its own rate
      configured from before it joined.
    </p>
  </section>

  <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-3 text-lg font-semibold text-slate-900">Managing presets</h2>
    <p class="text-sm leading-relaxed text-slate-600">
      The <a href="<?= e(url('presets.php')) ?>" class="text-blue-600 hover:underline">Presets</a> page lists every
      solar panel, charge controller, battery, wind turbine, backup generator, and location available to select
      from. Gray "Global" entries are shared with everyone; blue "Custom" entries are ones you've added yourself
      and only you can see or delete them. Add your own equipment there before selecting it on the Inputs form.
    </p>
  </section>

  <section class="rounded-xl border border-amber-200 bg-amber-50 p-6">
    <h2 class="mb-2 text-lg font-semibold text-amber-900">Important engineering note</h2>
    <p class="text-sm leading-relaxed text-amber-800">
      This tool produces first-pass sizing estimates for planning purposes only. Peak Sun Hour values in the
      location database are illustrative - use NREL PVWatts or PVGIS data for your exact site before finalizing a
      design. Final system design (string voltage/current limits, wire sizing, code compliance, permitting) should
      be verified by a licensed solar designer or electrician before installation.
    </p>
  </section>

</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

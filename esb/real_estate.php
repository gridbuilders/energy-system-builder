<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $details = [
            'name' => trim($_POST['name'] ?? ''),
            'street_number' => trim($_POST['street_number'] ?? ''),
            'street_name' => trim($_POST['street_name'] ?? ''),
            'unit' => trim($_POST['unit'] ?? ''),
            'city' => trim($_POST['city'] ?? ''),
            'state' => trim($_POST['state'] ?? ''),
            'zip' => trim($_POST['zip'] ?? ''),
            'country' => trim($_POST['country'] ?? ''),
            'contact_id' => trim($_POST['contact_id'] ?? ''),
            'is_consumer' => isset($_POST['is_consumer']),
            'is_producer' => isset($_POST['is_producer']),
            'usage_share_percent' => trim($_POST['usage_share_percent'] ?? ''),
            'production_share_percent' => trim($_POST['production_share_percent'] ?? ''),
            'usage_priority' => trim($_POST['usage_priority'] ?? ''),
        ];

        if ($action === 'create') {
            $newId = create_real_estate($user['id'], $details);
            flash_set('success', 'Real estate created.');
            redirect('real_estate.php?real_estate=' . $newId);
        } else {
            $realEstateId = (int) ($_POST['real_estate_id'] ?? 0);
            if (update_real_estate($realEstateId, $user['id'], $details)) {
                flash_set('success', 'Real estate updated.');
            }
        }
    } elseif ($action === 'delete') {
        $realEstateId = (int) ($_POST['real_estate_id'] ?? 0);
        $realEstate = get_owned_real_estate($realEstateId, $user['id']);
        if ($realEstate) {
            $blockers = real_estate_delete_blockers($realEstateId, $user['id']);
            if (!empty($blockers)) {
                flash_set('error', 'Can\'t delete "' . real_estate_display_label($realEstate) . '" - reassign or delete ' .
                    (count($blockers) === 1 ? 'this System' : 'these Systems') . ' first: ' . implode(', ', $blockers) . '.');
            } else {
                delete_real_estate($realEstateId, $user['id']);
                flash_set('success', 'Real estate deleted.');
            }
        }
    } elseif ($action === 'add_part') {
        $realEstateId = (int) ($_POST['real_estate_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash_set('error', 'Give the part a name (e.g. "South Roof").');
        } elseif (create_real_estate_part($realEstateId, $user['id'], [
            'name' => $name,
            'max_area_sqft' => (float) ($_POST['max_area_sqft'] ?? 0),
            'efficiency_percent' => (float) ($_POST['efficiency_percent'] ?? 100),
        ]) !== null) {
            recalculate_systems_on_real_estate($realEstateId, $user['id']);
            flash_set('success', 'Part added.');
            redirect('real_estate.php?real_estate=' . $realEstateId);
        }
    } elseif ($action === 'update_part') {
        $partId = (int) ($_POST['part_id'] ?? 0);
        $part = get_owned_real_estate_part($partId, $user['id']);
        if ($part && update_real_estate_part($partId, $user['id'], [
            'name' => trim($_POST['name'] ?? ''),
            'max_area_sqft' => (float) ($_POST['max_area_sqft'] ?? 0),
            'efficiency_percent' => (float) ($_POST['efficiency_percent'] ?? 100),
        ])) {
            recalculate_systems_on_real_estate((int) $part['real_estate_id'], $user['id']);
            flash_set('success', 'Part updated.');
            redirect('real_estate.php?real_estate=' . (int) $part['real_estate_id']);
        }
    } elseif ($action === 'delete_part') {
        $partId = (int) ($_POST['part_id'] ?? 0);
        $part = get_owned_real_estate_part($partId, $user['id']);
        if ($part && delete_real_estate_part($partId, $user['id'])) {
            recalculate_systems_on_real_estate((int) $part['real_estate_id'], $user['id']);
            flash_set('success', 'Part deleted.');
            redirect('real_estate.php?real_estate=' . (int) $part['real_estate_id']);
        }
    }
    redirect('real_estate.php');
}

$userContacts = list_user_contacts($user['id']);
$contactsById = [];
foreach ($userContacts as $c) {
    $contactsById[(int) $c['id']] = $c;
}
$realEstateList = list_user_real_estate($user['id']);
$realEstateById = [];
foreach ($realEstateList as $re) {
    $realEstateById[(int) $re['id']] = $re;
}

// Deep-link support: system_edit.php and systems.php link here with
// ?real_estate=<id> to jump straight to editing one property.
$openId = (int) ($_GET['real_estate'] ?? 0);

$pageTitle = 'Real Estate';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
  <p class="text-sm text-slate-500">The fixed properties your Systems are built on. Address and Contact stay here even if a System is swapped out.</p>
  <button type="button" onclick="openRealEstateModal()"
          class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    + New Real Estate
  </button>
</div>

<?php if (empty($realEstateList)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="text-slate-500">You don't have any real estate yet - add one, or it's created automatically the first time you build a System with an address on the Systems page.</p>
  </div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
  <?php foreach ($realEstateList as $re):
      $systems = get_real_estate_systems((int) $re['id'], $user['id']);
      $assignedContact = !empty($re['contact_id']) ? ($contactsById[(int) $re['contact_id']] ?? null) : null;
      $detailsJson = htmlspecialchars(json_encode($re), ENT_QUOTES);
  ?>
  <div class="curve border border-slate-200 bg-white p-5 shadow-sm<?= $openId === (int) $re['id'] ? ' ring-2 ring-blue-400' : '' ?>">
    <div class="flex items-start justify-between gap-2">
      <div class="min-w-0">
        <h3 class="truncate font-semibold text-slate-900"><?= e(real_estate_display_label($re)) ?></h3>
        <?php if (trim($re['name']) !== '' && real_estate_address_line($re) !== ''): ?>
        <p class="truncate text-sm text-slate-400"><?= e($re['name']) ?></p>
        <?php endif; ?>
      </div>
      <div class="flex shrink-0 items-center gap-2">
        <button type="button" onclick='openRealEstateModal(<?= $detailsJson ?>)' class="text-slate-400 hover:text-blue-600" aria-label="Edit real estate" title="Edit real estate">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" />
          </svg>
        </button>
        <?php if (empty($systems)): ?>
        <form method="post" onsubmit="return confirm('Delete this real estate? This cannot be undone.');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="real_estate_id" value="<?= (int) $re['id'] ?>">
          <button type="submit" class="text-slate-400 hover:text-red-600" aria-label="Delete real estate" title="Delete real estate">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
            </svg>
          </button>
        </form>
        <?php else: ?>
        <span class="text-slate-300" title="Reassign or delete its Systems first to delete this real estate">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
          </svg>
        </span>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($assignedContact): ?>
    <p class="mt-1 text-sm text-slate-600">
      Contact: <a href="<?= e(url('contacts.php')) ?>" class="text-blue-600 hover:underline"><?= e(contact_display_label($assignedContact)) ?></a>
    </p>
    <?php endif; ?>

    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-xs">
      <?php if ($re['is_consumer']): ?><span class="rounded-full bg-blue-50 px-2 py-0.5 font-medium text-blue-700">Consumer</span><?php endif; ?>
      <?php if ($re['is_producer']): ?><span class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">Producer</span><?php endif; ?>
      <?php if ($re['usage_priority'] !== null): ?><span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-600">Usage priority <?= (int) $re['usage_priority'] ?></span><?php endif; ?>
      <?php if ($re['usage_share_percent'] !== null): ?><span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-600">Usage <?= rtrim(rtrim(number_format((float) $re['usage_share_percent'], 2), '0'), '.') ?>%</span><?php endif; ?>
      <?php if ($re['production_share_percent'] !== null): ?><span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-600">Production <?= rtrim(rtrim(number_format((float) $re['production_share_percent'], 2), '0'), '.') ?>%</span><?php endif; ?>
    </div>

    <p class="mb-1 mt-4 text-xs font-medium uppercase tracking-wide text-slate-400">
      <?= count($systems) ?> System<?= count($systems) === 1 ? '' : 's' ?>
    </p>
    <?php if (empty($systems)): ?>
      <p class="text-sm text-slate-400">No System built here yet.</p>
    <?php else: ?>
    <ul class="space-y-1">
      <?php foreach ($systems as $s): ?>
      <li>
        <a href="<?= e(url('system_edit.php?system=' . $s['id'])) ?>" class="text-sm text-blue-600 hover:underline">
          <?= e($s['name']) ?>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php $parts = list_real_estate_parts((int) $re['id'], $user['id']); ?>
    <details class="mt-4 border-t border-slate-100 pt-3"<?= $openId === (int) $re['id'] ? ' open' : '' ?>>
      <summary class="cursor-pointer text-xs font-medium uppercase tracking-wide text-slate-400">
        Parts (<?= count($parts) ?>) <span class="normal-case text-slate-400">- area &amp; orientation efficiency</span>
      </summary>
      <div class="mt-3 space-y-2">
        <?php foreach ($parts as $p): ?>
        <form method="post" class="flex flex-wrap items-center gap-1.5 rounded-lg border border-slate-100 p-2">
          <?= csrf_field() ?>
          <input type="hidden" name="part_id" value="<?= (int) $p['id'] ?>">
          <input type="text" name="name" value="<?= e($p['name']) ?>" placeholder="Name"
                 class="field min-w-0 flex-1 basis-24 text-sm">
          <input type="number" step="0.01" min="0" name="max_area_sqft" value="<?= e((string) (float) $p['max_area_sqft']) ?>"
                 title="Max area (sq ft)" placeholder="Max sqft" class="field w-20 text-sm">
          <div class="flex items-center gap-1">
            <input type="number" step="1" min="0" max="100" name="efficiency_percent"
                   value="<?= e((string) (float) $p['efficiency_percent']) ?>" title="Efficiency % of full south-facing performance"
                   class="field w-16 text-sm">
            <span class="text-xs text-slate-400">%</span>
          </div>
          <button type="submit" name="action" value="update_part" class="text-slate-400 hover:text-blue-600" title="Save">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
          </button>
          <button type="submit" name="action" value="delete_part" class="text-slate-400 hover:text-red-600" title="Delete part"
                  onclick="return confirm('Delete this part?');">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </form>
        <?php endforeach; ?>

        <form method="post" class="flex flex-wrap items-center gap-1.5 rounded-lg border border-dashed border-slate-200 p-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_part">
          <input type="hidden" name="real_estate_id" value="<?= (int) $re['id'] ?>">
          <input type="text" name="name" placeholder="e.g. South Roof" required class="field min-w-0 flex-1 basis-24 text-sm">
          <input type="number" step="0.01" min="0" name="max_area_sqft" placeholder="Max sqft" class="field w-20 text-sm">
          <div class="flex items-center gap-1">
            <input type="number" step="1" min="0" max="100" name="efficiency_percent" value="100" class="field w-16 text-sm">
            <span class="text-xs text-slate-400">%</span>
          </div>
          <button type="submit" class="rounded-lg bg-blue-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-blue-700">+ Add</button>
        </form>
        <p class="text-xs text-slate-400">
          Efficiency defaults to 100% (full south-facing performance) - lower it for west/east/partial-shade sections.
        </p>
      </div>
    </details>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Create/Edit real estate modal (shared - JS fills it in for edit mode) -->
<div id="real-estate-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
  <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-lg">
    <h3 id="real-estate-modal-title" class="mb-4 text-lg font-semibold text-slate-900">New Real Estate</h3>
    <form method="post" id="real-estate-modal-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="real-estate-modal-action" value="create">
      <input type="hidden" name="real_estate_id" id="real-estate-modal-id" value="">

      <label class="mb-1 block text-sm font-medium text-slate-700" for="rem-name">Label (optional)</label>
      <input type="text" id="rem-name" name="name" placeholder="e.g. Rincón Clinic - Roof A"
             class="mb-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
      <p class="mb-4 -mt-3 text-xs text-slate-400">Shown only if the address below is blank - otherwise the address is used everywhere.</p>

      <h4 class="mb-2 text-sm font-semibold text-slate-700">Address</h4>
      <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <input type="text" name="street_number" id="rem-street_number" placeholder="Number" class="field col-span-1">
        <input type="text" name="street_name" id="rem-street_name" placeholder="Street" class="field col-span-3 sm:col-span-2">
        <input type="text" name="unit" id="rem-unit" placeholder="Unit" class="field col-span-1">
        <input type="text" name="city" id="rem-city" placeholder="City" class="field col-span-2">
        <input type="text" name="state" id="rem-state" placeholder="State/Province" class="field col-span-1">
        <input type="text" name="zip" id="rem-zip" placeholder="ZIP/Postal" class="field col-span-1">
        <input type="text" name="country" id="rem-country" placeholder="Country" class="field col-span-2">
      </div>

      <div class="mb-5">
        <div class="mb-2 flex items-center justify-between">
          <h4 class="text-sm font-semibold text-slate-700">Contact</h4>
          <a href="<?= e(url('contacts.php')) ?>" class="text-xs text-blue-600 hover:underline" target="_blank">+ New contact</a>
        </div>
        <select name="contact_id" id="rem-contact_id" class="field w-full">
          <option value="">&mdash; No contact assigned &mdash;</option>
          <?php foreach ($userContacts as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e(contact_display_label($c)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="mb-5">
        <h4 class="mb-2 text-sm font-semibold text-slate-700">Grid Role</h4>
        <p class="mb-2 text-xs text-slate-400">
          To be part of a microgrid, a property must consume energy, produce energy, or both.
        </p>
        <div class="mb-3 flex gap-4">
          <label class="flex items-center gap-1.5 text-sm text-slate-700">
            <input type="checkbox" name="is_consumer" id="rem-is_consumer" class="rounded border-slate-300"> Consumer
          </label>
          <label class="flex items-center gap-1.5 text-sm text-slate-700">
            <input type="checkbox" name="is_producer" id="rem-is_producer" class="rounded border-slate-300"> Producer
          </label>
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="mb-1 block text-xs text-slate-500" for="rem-usage_share_percent">Usage Share %</label>
            <input type="number" step="0.01" min="0" max="100" name="usage_share_percent" id="rem-usage_share_percent"
                   placeholder="e.g. 25" class="field w-full">
          </div>
          <div>
            <label class="mb-1 block text-xs text-slate-500" for="rem-production_share_percent">Production Share %</label>
            <input type="number" step="0.01" min="0" max="100" name="production_share_percent" id="rem-production_share_percent"
                   placeholder="e.g. 10" class="field w-full">
          </div>
          <div>
            <label class="mb-1 block text-xs text-slate-500" for="rem-usage_priority">Usage Priority</label>
            <select name="usage_priority" id="rem-usage_priority" class="field w-full">
              <option value="">N/A</option>
              <option value="1">1 (highest)</option>
              <option value="2">2</option>
              <option value="3">3</option>
              <option value="4">4 (lowest)</option>
            </select>
          </div>
        </div>
        <p class="mt-2 text-xs text-slate-400">
          Percentages are of a microgrid's total usage/production, not this property's own consumption. Leave blank
          until this property is actually on a microgrid.
        </p>
      </div>

      <div class="flex gap-2">
        <button type="button" onclick="closeRealEstateModal()"
                class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" id="real-estate-modal-submit" class="flex-1 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Create</button>
      </div>
    </form>
  </div>
</div>

<script>
  const realEstateModalFields = ['name', 'street_number', 'street_name', 'unit', 'city', 'state', 'zip', 'country', 'contact_id',
    'usage_share_percent', 'production_share_percent', 'usage_priority'];

  function openRealEstateModal(realEstate) {
    const modal = document.getElementById('real-estate-modal');
    const isEdit = !!realEstate;
    document.getElementById('real-estate-modal-title').textContent = isEdit ? 'Edit Real Estate' : 'New Real Estate';
    document.getElementById('real-estate-modal-action').value = isEdit ? 'update' : 'create';
    document.getElementById('real-estate-modal-id').value = isEdit ? realEstate.id : '';
    document.getElementById('real-estate-modal-submit').textContent = isEdit ? 'Save' : 'Create';
    realEstateModalFields.forEach(f => {
      document.getElementById('rem-' + f).value = isEdit ? (realEstate[f] || '') : '';
    });
    // Checkboxes: default to checked (consumer + producer) for a brand-new
    // property, matching the database's own defaults.
    document.getElementById('rem-is_consumer').checked = isEdit ? !!Number(realEstate.is_consumer) : true;
    document.getElementById('rem-is_producer').checked = isEdit ? !!Number(realEstate.is_producer) : true;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  }

  function closeRealEstateModal() {
    const modal = document.getElementById('real-estate-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }

  <?php if ($openId > 0): ?>
  openRealEstateModal(<?= json_encode($realEstateById[$openId] ?? null) ?>);
  <?php endif; ?>
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

$detailFields = ['real_estate_id', 'street_number', 'street_name', 'unit', 'city', 'state', 'zip', 'country', 'contact_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash_set('error', 'Please give the system a name.');
            redirect('systems.php');
        }
        $details = [];
        foreach ($detailFields as $f) {
            $details[$f] = trim($_POST[$f] ?? '');
        }
        $newId = create_default_system($user['id'], $name, $details);
        flash_set('success', 'System created.');
        redirect('system_edit.php?system=' . $newId);
    } elseif ($action === 'delete') {
        $systemId = (int) ($_POST['system_id'] ?? 0);
        $system = get_owned_system($systemId, $user['id']);
        if ($system) {
            $blockers = system_delete_blockers($systemId);
            if (!empty($blockers)) {
                flash_set('error', 'Can\'t delete "' . system_display_label($system) . '" - remove it from ' .
                    (count($blockers) === 1 ? 'the microgrid' : 'these microgrids') . ' first: ' . implode(', ', $blockers) . '.');
            } else {
                $stmt = db()->prepare('DELETE FROM systems WHERE id = ?');
                $stmt->execute([$systemId]);
                flash_set('success', 'System deleted.');
            }
        }
    } elseif ($action === 'update_details') {
        $systemId = (int) ($_POST['system_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash_set('error', 'Please give the system a name.');
            redirect('systems.php');
        }
        $details = ['name' => $name];
        foreach ($detailFields as $f) {
            $details[$f] = trim($_POST[$f] ?? '');
        }
        if (update_system_details($systemId, $user['id'], $details)) {
            flash_set('success', 'System details updated.');
        }
    }
    redirect('systems.php');
}

$microgrids = list_user_microgrids($user['id']);
$filter = $_GET['microgrid'] ?? 'all';

$allSystems = list_user_systems($user['id']);
$userContacts = list_user_contacts($user['id']);
$contactsById = [];
foreach ($userContacts as $c) {
    $contactsById[(int) $c['id']] = $c;
}
$userRealEstate = list_user_real_estate($user['id']);
$realEstateById = [];
foreach ($userRealEstate as $re) {
    $realEstateById[(int) $re['id']] = $re;
}

// Build a system_id => [microgrid names] map in one pass, so each card
// can show its badges without a query per card.
$membershipMap = [];
foreach ($allSystems as $s) {
    $membershipMap[$s['id']] = get_system_microgrids((int) $s['id']);
}
$panelIdMap = get_systems_panel_ids(array_column($allSystems, 'id'));

if ($filter === 'unassigned') {
    $systems = array_values(array_filter($allSystems, fn($s) => empty($membershipMap[$s['id']])));
} elseif ($filter !== 'all' && ctype_digit((string) $filter)) {
    $filterId = (int) $filter;
    $systems = array_values(array_filter($allSystems, function ($s) use ($membershipMap, $filterId) {
        return in_array($filterId, array_column($membershipMap[$s['id']], 'id'), true);
    }));
} else {
    $systems = $allSystems;
    $filter = 'all';
}

$pageTitle = 'Systems';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
  <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
    <p class="text-sm text-slate-500">Each System is an independent infrastructure design with its own inputs and results.</p>
    <?php if (!empty($microgrids)): ?>
    <form method="get" class="flex items-center gap-2">
      <label for="microgrid-filter" class="text-sm font-medium text-slate-600">Filter:</label>
      <select id="microgrid-filter" name="microgrid" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All Systems</option>
        <option value="unassigned" <?= $filter === 'unassigned' ? 'selected' : '' ?>>Not in a Microgrid</option>
        <?php foreach ($microgrids as $mg): ?>
        <option value="<?= (int) $mg['id'] ?>" <?= (string) $filter === (string) $mg['id'] ? 'selected' : '' ?>><?= e($mg['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php endif; ?>
  </div>
  <button type="button" onclick="openSystemModal()"
          class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    + New System
  </button>
</div>

<?php if (empty($systems)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="text-slate-500"><?= $filter === 'all' ? "You don't have any systems yet." : 'No systems match this filter.' ?></p>
  </div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
  <?php foreach ($systems as $s):
      $calc = get_calculations($s['id']);
      $systemMicrogrids = $membershipMap[$s['id']];
      $assignedRealEstate = $realEstateById[(int) $s['real_estate_id']] ?? null;
      $addressLine = $assignedRealEstate ? real_estate_address_line($assignedRealEstate) : '';
      $assignedContact = ($assignedRealEstate && !empty($assignedRealEstate['contact_id']))
          ? ($contactsById[(int) $assignedRealEstate['contact_id']] ?? null) : null;
      $contactName = $assignedContact ? contact_display_label($assignedContact) : '';
      $detailsJson = htmlspecialchars(json_encode($s), ENT_QUOTES);
  ?>
  <div class="curve border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-2">
      <div class="min-w-0">
        <h3 class="truncate font-semibold text-slate-900"><?= e($addressLine !== '' ? $addressLine : $s['name']) ?></h3>
        <?php if ($addressLine !== ''): ?>
        <p class="truncate text-sm text-slate-400"><?= e($s['name']) ?></p>
        <?php endif; ?>
        <?php if ($contactName !== ''): ?>
        <p class="mt-0.5 truncate text-xs text-slate-400">Contact: <?= e($contactName) ?></p>
        <?php endif; ?>
      </div>
      <div class="flex shrink-0 items-center gap-2">
        <?php if (array_key_exists($s['id'], $panelIdMap) && $panelIdMap[$s['id']] === null): ?>
        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700"
              title="No panel selected - battery-only asset (e.g. a central storage hub)">
          Storage-only
        </span>
        <?php endif; ?>
        <button type="button" onclick='openSystemModal(<?= $detailsJson ?>)' class="text-slate-400 hover:text-blue-600" aria-label="Edit system details" title="Edit name/address/contact">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" />
          </svg>
        </button>
        <?php if (empty($systemMicrogrids)): ?>
        <form method="post" onsubmit="return confirm('Delete this system? This cannot be undone.');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="system_id" value="<?= (int) $s['id'] ?>">
          <button type="submit" class="text-slate-400 hover:text-red-600" aria-label="Delete system" title="Delete system">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
            </svg>
          </button>
        </form>
        <?php else: ?>
        <span class="text-slate-300" title="Remove from its microgrid(s) to delete this system">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
          </svg>
        </span>
        <?php endif; ?>
      </div>
    </div>
    <?php if (!empty($systemMicrogrids)): ?>
    <div class="mt-2 flex flex-wrap gap-1">
      <?php foreach ($systemMicrogrids as $mg): ?>
      <a href="<?= e(url('microgrid_dashboard.php?microgrid=' . $mg['id'])) ?>"
         class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 hover:bg-blue-100">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.75a1.875 1.875 0 1 0 0 3.75 1.875 1.875 0 0 0 0-3.75ZM5.25 16.5a1.875 1.875 0 1 0 0 3.75 1.875 1.875 0 0 0 0-3.75Zm13.5 0a1.875 1.875 0 1 0 0 3.75 1.875 1.875 0 0 0 0-3.75ZM12 7.5v4.5m0 0-6.108 6.108M12 12l6.108 6.108" />
        </svg>
        <?= e($mg['name']) ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($calc): ?>
    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
      <dt class="text-slate-500">Panels</dt><dd class="text-right font-medium text-slate-900"><?= (int) $calc['panel_count'] ?></dd>
      <dt class="text-slate-500">Batteries</dt><dd class="text-right font-medium text-slate-900"><?= (int) $calc['batteries_total'] ?></dd>
      <dt class="text-slate-500">Est. Cost</dt><dd class="text-right font-medium text-slate-900"><?= money((float) $calc['cost_total']) ?></dd>
    </dl>
    <?php else: ?>
    <p class="mt-3 text-sm text-slate-400">Not configured yet.</p>
    <?php endif; ?>
    <p class="mt-3 text-xs text-slate-400">Updated <?= e(date('M j, Y', strtotime($s['updated_at']))) ?></p>
    <div class="mt-4 flex gap-2">
      <a href="<?= e(url('dashboard.php?system=' . $s['id'])) ?>"
         class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-center text-sm font-medium text-slate-700 hover:bg-slate-50">View</a>
      <a href="<?= e(url('system_edit.php?system=' . $s['id'])) ?>"
         class="flex-1 rounded-lg bg-blue-600 px-3 py-2 text-center text-sm font-medium text-white hover:bg-blue-700">Edit Inputs</a>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Create/Edit system details modal (shared - JS fills it in for edit mode) -->
<div id="system-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
  <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-lg">
    <h3 id="system-modal-title" class="mb-4 text-lg font-semibold text-slate-900">New System</h3>
    <form method="post" id="system-modal-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="system-modal-action" value="create">
      <input type="hidden" name="system_id" id="system-modal-id" value="">

      <label class="mb-1 block text-sm font-medium text-slate-700" for="sm-name">System name</label>
      <input type="text" id="sm-name" name="name" required placeholder="e.g. Main Battery Hub"
             class="mb-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
      <p class="mb-4 -mt-3 text-xs text-slate-400">Used to tell apart multiple systems at the same property.</p>

      <div class="mb-2 flex items-center justify-between">
        <label class="block text-sm font-medium text-slate-700" for="sm-real_estate_id">Real Estate (property)</label>
        <a id="sm-real-estate-edit-link" href="<?= e(url('real_estate.php')) ?>" class="hidden text-xs text-blue-600 hover:underline" target="_blank">Edit this property &rarr;</a>
      </div>
      <select name="real_estate_id" id="sm-real_estate_id" class="field mb-1 w-full" onchange="onRealEstateSelectChange()">
        <option value="">&mdash; Create new property (fill in address below) &mdash;</option>
        <?php foreach ($userRealEstate as $re): ?>
        <option value="<?= (int) $re['id'] ?>"><?= e(real_estate_display_label($re)) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="mb-4 text-xs text-slate-400">
        A Real Estate is the fixed property - address and contact stay with it even if you reassign which System is
        built there. Pick an existing one, or leave this on "Create new" and fill in the address below.
      </p>

      <div id="sm-new-property-fields">
        <h4 class="mb-2 text-sm font-semibold text-slate-700">Address</h4>
        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <input type="text" name="street_number" id="sm-street_number" placeholder="Number" class="field col-span-1">
          <input type="text" name="street_name" id="sm-street_name" placeholder="Street" class="field col-span-3 sm:col-span-2">
          <input type="text" name="unit" id="sm-unit" placeholder="Unit" class="field col-span-1">
          <input type="text" name="city" id="sm-city" placeholder="City" class="field col-span-2">
          <input type="text" name="state" id="sm-state" placeholder="State/Province" class="field col-span-1">
          <input type="text" name="zip" id="sm-zip" placeholder="ZIP/Postal" class="field col-span-1">
          <input type="text" name="country" id="sm-country" placeholder="Country" class="field col-span-2">
        </div>

        <div class="mb-5">
          <div class="mb-2 flex items-center justify-between">
            <h4 class="text-sm font-semibold text-slate-700">Contact</h4>
            <a href="<?= e(url('contacts.php')) ?>" class="text-xs text-blue-600 hover:underline" target="_blank">+ New contact</a>
          </div>
          <select name="contact_id" id="sm-contact_id" class="field w-full">
            <option value="">&mdash; No contact assigned &mdash;</option>
            <?php foreach ($userContacts as $c): ?>
            <option value="<?= (int) $c['id'] ?>"><?= e(contact_display_label($c)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="flex gap-2">
        <button type="button" onclick="closeSystemModal()"
                class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" id="system-modal-submit" class="flex-1 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Create</button>
      </div>
    </form>
  </div>
</div>

<script>
  const systemModalFields = ['name', 'real_estate_id'];
  // Real Estate id -> its edit-page URL, so the "Edit this property" link can update when the selection changes.
  const realEstateEditUrls = {
    <?php foreach ($userRealEstate as $re): ?>
    <?= (int) $re['id'] ?>: <?= json_encode(url('real_estate.php?real_estate=' . $re['id'])) ?>,
    <?php endforeach; ?>
  };

  function onRealEstateSelectChange() {
    const selected = document.getElementById('sm-real_estate_id').value;
    const newPropertyFields = document.getElementById('sm-new-property-fields');
    const editLink = document.getElementById('sm-real-estate-edit-link');
    if (selected === '') {
      newPropertyFields.classList.remove('hidden');
      editLink.classList.add('hidden');
    } else {
      newPropertyFields.classList.add('hidden');
      editLink.classList.remove('hidden');
      editLink.href = realEstateEditUrls[selected] || '<?= e(url('real_estate.php')) ?>';
    }
  }

  function openSystemModal(system) {
    const modal = document.getElementById('system-modal');
    const isEdit = !!system;
    document.getElementById('system-modal-title').textContent = isEdit ? 'Edit System Details' : 'New System';
    document.getElementById('system-modal-action').value = isEdit ? 'update_details' : 'create';
    document.getElementById('system-modal-id').value = isEdit ? system.id : '';
    document.getElementById('system-modal-submit').textContent = isEdit ? 'Save' : 'Create';
    systemModalFields.forEach(f => {
      document.getElementById('sm-' + f).value = isEdit ? (system[f] || '') : '';
    });
    // A brand-new System always starts as "create new property"; an existing
    // System keeps pointing at whatever property it's already assigned to.
    ['street_number', 'street_name', 'unit', 'city', 'state', 'zip', 'country', 'contact_id'].forEach(f => {
      document.getElementById('sm-' + f).value = '';
    });
    onRealEstateSelectChange();
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  }

  function closeSystemModal() {
    const modal = document.getElementById('system-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

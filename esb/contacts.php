<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $details = [
            'first_name' => trim($_POST['first_name'] ?? ''),
            'middle_name' => trim($_POST['middle_name'] ?? ''),
            'last_name' => trim($_POST['last_name'] ?? ''),
            'phone1' => trim($_POST['phone1'] ?? ''),
            'phone2' => trim($_POST['phone2'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'notes' => trim($_POST['notes'] ?? ''),
        ];
        if ($details['first_name'] === '' && $details['last_name'] === '' && $details['email'] === '') {
            flash_set('error', 'Please give the contact at least a name or an email.');
            redirect('contacts.php');
        }

        if ($action === 'create') {
            create_contact($user['id'], $details);
            flash_set('success', 'Contact created.');
        } else {
            $contactId = (int) ($_POST['contact_id'] ?? 0);
            if (update_contact($contactId, $user['id'], $details)) {
                flash_set('success', 'Contact updated.');
            }
        }
    } elseif ($action === 'delete') {
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        if (delete_contact($contactId, $user['id'])) {
            flash_set('success', 'Contact deleted. Any Systems linked to it are now unassigned (not deleted).');
        }
    }
    redirect('contacts.php');
}

$q = trim($_GET['q'] ?? '');
$contacts = list_user_contacts($user['id'], $q);

$pageTitle = 'Contacts';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
  <p class="text-sm text-slate-500">People you work with - owners, decision-makers, tenants. Assign them to Systems from the Systems page.</p>
  <button type="button" onclick="openContactModal()"
          class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
    + New Contact
  </button>
</div>

<form method="get" class="mb-6 max-w-md">
  <div class="relative">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name, email, or phone..."
           class="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
    <svg xmlns="http://www.w3.org/2000/svg" class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
    </svg>
  </div>
</form>

<?php if (empty($contacts)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="text-slate-500">
      <?= $q !== '' ? 'No contacts match your search.' : "You don't have any contacts yet - add one, or assign one from a System's Edit panel on the Systems page." ?>
    </p>
  </div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
  <?php foreach ($contacts as $c):
      $systems = get_contact_systems((int) $c['id'], $user['id']);
      $detailsJson = htmlspecialchars(json_encode($c), ENT_QUOTES);
  ?>
  <div class="curve border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-2">
      <h3 class="min-w-0 truncate font-semibold text-slate-900"><?= e(contact_display_label($c)) ?></h3>
      <div class="flex shrink-0 items-center gap-2">
        <button type="button" onclick='openContactModal(<?= $detailsJson ?>)' class="text-slate-400 hover:text-blue-600" aria-label="Edit contact" title="Edit contact">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" />
          </svg>
        </button>
        <form method="post" onsubmit="return confirm('Delete this contact? Any Systems assigned to it will become unassigned (they are not deleted).');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="contact_id" value="<?= (int) $c['id'] ?>">
          <button type="submit" class="text-slate-400 hover:text-red-600" aria-label="Delete contact" title="Delete contact">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
            </svg>
          </button>
        </form>
      </div>
    </div>
    <?php if ($c['email'] !== ''): ?><p class="mt-1 text-sm text-slate-600"><?= e($c['email']) ?></p><?php endif; ?>
    <?php if ($c['phone1'] !== ''): ?><p class="text-sm text-slate-600"><?= e($c['phone1']) ?></p><?php endif; ?>
    <?php if ($c['phone2'] !== ''): ?><p class="text-sm text-slate-600"><?= e($c['phone2']) ?></p><?php endif; ?>
    <?php if (trim((string) $c['notes']) !== ''): ?><p class="mt-2 text-sm italic text-slate-500"><?= e($c['notes']) ?></p><?php endif; ?>

    <p class="mb-1 mt-4 text-xs font-medium uppercase tracking-wide text-slate-400">
      <?= count($systems) ?> System<?= count($systems) === 1 ? '' : 's' ?>
    </p>
    <?php if (empty($systems)): ?>
      <p class="text-sm text-slate-400">Not assigned to any System yet.</p>
    <?php else: ?>
    <ul class="space-y-1">
      <?php foreach ($systems as $s): ?>
      <li>
        <a href="<?= e(url('system_edit.php?system=' . $s['id'])) ?>" class="text-sm text-blue-600 hover:underline">
          <?= e(system_display_label($s)) ?>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Create/Edit contact modal (shared - JS fills it in for edit mode) -->
<div id="contact-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
  <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-xl bg-white p-6 shadow-lg">
    <h3 id="contact-modal-title" class="mb-4 text-lg font-semibold text-slate-900">New Contact</h3>
    <form method="post" id="contact-modal-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="contact-modal-action" value="create">
      <input type="hidden" name="contact_id" id="contact-modal-id" value="">

      <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
        <input type="text" name="first_name" id="cm-first_name" placeholder="First name" class="field">
        <input type="text" name="middle_name" id="cm-middle_name" placeholder="Middle name" class="field">
        <input type="text" name="last_name" id="cm-last_name" placeholder="Last name" class="field">
        <input type="text" name="phone1" id="cm-phone1" placeholder="Phone 1" class="field">
        <input type="text" name="phone2" id="cm-phone2" placeholder="Phone 2" class="field">
        <input type="email" name="email" id="cm-email" placeholder="Email" class="field">
      </div>
      <textarea name="notes" id="cm-notes" rows="3" placeholder="Notes (optional)"
                class="mb-5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"></textarea>

      <div class="flex gap-2">
        <button type="button" onclick="closeContactModal()"
                class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" id="contact-modal-submit" class="flex-1 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Create</button>
      </div>
    </form>
  </div>
</div>

<script>
  const contactModalFields = ['first_name', 'middle_name', 'last_name', 'phone1', 'phone2', 'email', 'notes'];

  function openContactModal(contact) {
    const modal = document.getElementById('contact-modal');
    const isEdit = !!contact;
    document.getElementById('contact-modal-title').textContent = isEdit ? 'Edit Contact' : 'New Contact';
    document.getElementById('contact-modal-action').value = isEdit ? 'update' : 'create';
    document.getElementById('contact-modal-id').value = isEdit ? contact.id : '';
    document.getElementById('contact-modal-submit').textContent = isEdit ? 'Save' : 'Create';
    contactModalFields.forEach(f => {
      document.getElementById('cm-' + f).value = isEdit ? (contact[f] || '') : '';
    });
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  }

  function closeContactModal() {
    const modal = document.getElementById('contact-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

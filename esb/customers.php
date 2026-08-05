<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if (!is_commercial_account($user)) {
    flash_set('error', 'Customers (CRM) is a commercial-tier feature. Switch your account to Commercial in Account Settings to use it.');
    redirect('account_settings.php');
}

$allSystems = list_user_systems($user['id']);

// Group systems by owner (keyed by email when present, otherwise by full
// name so two owners who happen to share a name but have no email on file
// don't get silently merged into one record).
$customers = [];
foreach ($allSystems as $s) {
    $ownerName = system_owner_name($s);
    if ($ownerName === '' && trim($s['owner_email']) === '') {
        continue; // no owner info recorded for this system - nothing to register
    }
    $key = trim($s['owner_email']) !== '' ? strtolower(trim($s['owner_email'])) : 'name:' . strtolower($ownerName);
    if (!isset($customers[$key])) {
        $customers[$key] = [
            'name' => $ownerName !== '' ? $ownerName : '(no name on file)',
            'email' => $s['owner_email'],
            'phone1' => $s['owner_phone1'],
            'phone2' => $s['owner_phone2'],
            'systems' => [],
        ];
    }
    $customers[$key]['systems'][] = $s;
}
usort($customers, fn($a, $b) => strcasecmp($a['name'], $b['name']));

$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $needle = strtolower($q);
    $customers = array_values(array_filter($customers, function ($c) use ($needle) {
        if (str_contains(strtolower($c['name']), $needle)) return true;
        if (str_contains(strtolower($c['email']), $needle)) return true;
        if (str_contains(strtolower($c['phone1']), $needle)) return true;
        if (str_contains(strtolower($c['phone2']), $needle)) return true;
        foreach ($c['systems'] as $s) {
            if (str_contains(strtolower(system_address_line($s)), $needle)) return true;
        }
        return false;
    }));
}

$pageTitle = 'Customers';
require __DIR__ . '/includes/layout_top.php';
?>

<p class="mb-4 text-sm text-slate-500">
  A searchable registry built from every System's Owner details - one entry per unique owner, with every System (and
  its Projects) they're tied to.
</p>

<form method="get" class="mb-6 max-w-md">
  <div class="relative">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name, email, phone, or address..."
           class="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
    <svg xmlns="http://www.w3.org/2000/svg" class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
    </svg>
  </div>
</form>

<?php if (empty($customers)): ?>
  <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
    <p class="text-slate-500">
      <?= $q !== '' ? 'No customers match your search.' : "No owner details on file yet - add them from a System's Edit panel on the Systems page." ?>
    </p>
  </div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
  <?php foreach ($customers as $c): ?>
  <div class="curve border border-slate-200 bg-white p-5 shadow-sm">
    <h3 class="font-semibold text-slate-900"><?= e($c['name']) ?></h3>
    <?php if ($c['email'] !== ''): ?><p class="mt-1 text-sm text-slate-600"><?= e($c['email']) ?></p><?php endif; ?>
    <?php if ($c['phone1'] !== ''): ?><p class="text-sm text-slate-600"><?= e($c['phone1']) ?></p><?php endif; ?>
    <?php if ($c['phone2'] !== ''): ?><p class="text-sm text-slate-600"><?= e($c['phone2']) ?></p><?php endif; ?>

    <p class="mb-1 mt-4 text-xs font-medium uppercase tracking-wide text-slate-400">
      <?= count($c['systems']) ?> System<?= count($c['systems']) === 1 ? '' : 's' ?>
    </p>
    <ul class="space-y-1">
      <?php foreach ($c['systems'] as $s): ?>
      <li>
        <a href="<?= e(url('system_edit.php?system=' . $s['id'])) ?>" class="text-sm text-blue-600 hover:underline">
          <?= e(system_display_label($s)) ?>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_account_type') {
        $accountType = $_POST['account_type'] ?? 'standard';
        if (!in_array($accountType, ['standard', 'commercial'], true)) {
            flash_set('error', 'Please choose a valid account type.');
        } else {
            set_account_type($user['id'], $accountType);
            flash_set('success', 'Account type updated.');
        }
    }
    redirect('account_settings.php');
}

$pageTitle = 'Account Settings';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-2xl space-y-6">

  <!-- Account tier -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Account Tier</h2>
    <div class="p-5">
      <p class="mb-4 text-sm text-slate-500">
        <strong>Standard</strong> is the free/community tier. <strong>Commercial</strong> unlocks
        commercial-only features as they roll out (e.g. payments, CRM) and is intended for
        professional/business use of this tool.
      </p>
      <form method="post" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_account_type">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 text-sm transition
                        <?= $user['account_type'] === 'standard' ? 'border-blue-500 bg-blue-50' : 'border-slate-200 hover:bg-slate-50' ?>">
            <input type="radio" name="account_type" value="standard" class="mt-1"
                   <?= $user['account_type'] === 'standard' ? 'checked' : '' ?>>
            <span>
              <span class="block font-semibold text-slate-900">Standard</span>
              <span class="block text-slate-500">Free/community version.</span>
            </span>
          </label>
          <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 text-sm transition
                        <?= $user['account_type'] === 'commercial' ? 'border-blue-500 bg-blue-50' : 'border-slate-200 hover:bg-slate-50' ?>">
            <input type="radio" name="account_type" value="commercial" class="mt-1"
                   <?= $user['account_type'] === 'commercial' ? 'checked' : '' ?>>
            <span>
              <span class="block font-semibold text-slate-900">Commercial</span>
              <span class="block text-slate-500">Unlocks commercial-only features.</span>
            </span>
          </label>
        </div>
        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
          Save
        </button>
      </form>
    </div>
  </section>

  <!-- Basic account info (read-only for now) -->
  <section class="curve border border-slate-200 bg-white shadow-sm">
    <h2 class="curve-t bg-slate-800 px-5 py-3 text-sm font-semibold text-white">Account Info</h2>
    <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2">
      <div>
        <p class="lbl">Name</p>
        <p class="text-sm text-slate-900"><?= e($user['name']) ?></p>
      </div>
      <div>
        <p class="lbl">Email</p>
        <p class="text-sm text-slate-900"><?= e($user['email']) ?></p>
      </div>
      <div>
        <p class="lbl">Member Since</p>
        <p class="text-sm text-slate-900"><?= e(date('M j, Y', strtotime($user['created_at']))) ?></p>
      </div>
    </div>
  </section>

</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>

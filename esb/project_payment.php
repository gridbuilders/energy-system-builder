<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if (!is_commercial_account($user)) {
    flash_set('error', 'Payments is a commercial-tier feature.');
    redirect('account_settings.php');
}

$projectId = (int) ($_GET['project'] ?? $_POST['project_id'] ?? 0);
$project = get_owned_project($projectId, $user['id']);
if (!$project) {
    flash_set('error', 'Project not found.');
    redirect('projects.php');
}
$system = get_owned_system((int) $project['system_id'], $user['id']);

$settings = get_payment_settings($user['id']);
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $amount = (float) ($_POST['amount'] ?? 0);
    $balance = project_balance_due($project);
    if ($amount <= 0 || $amount > $balance + 0.001) {
        $result = ['ok' => false, 'error' => 'Enter an amount between $0.01 and ' . money($balance) . '.'];
    } else {
        $result = paypal_capture_order($user['id'], $project, $amount);
        if ($result['ok']) {
            $project = get_owned_project($projectId, $user['id']); // reload fresh paid_amount/status
        }
    }
}

$balance = project_balance_due($project);
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<title>Payment - <?= e(APP_NAME) ?></title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/tailwindcss/3.4.3/tailwind.min.js"></script>
<link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>">
</head>
<body class="flex h-full min-h-screen items-center justify-center bg-slate-100 p-4">
<div class="w-full max-w-md">

  <div class="curve border border-slate-200 bg-white p-8 text-center shadow-lg">
    <img src="<?= e(url('assets/app_logo.png')) ?>" alt="" class="mx-auto mb-4 h-10 w-10 rounded" onerror="this.style.display='none'">
    <h1 class="text-lg font-semibold text-slate-900"><?= e($project['name']) ?></h1>
    <?php if ($system): ?>
    <p class="text-sm text-slate-500"><?= e(system_display_label($system)) ?></p>
    <?php endif; ?>

    <div class="my-6 rounded-xl bg-slate-50 p-5">
      <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Balance Due</p>
      <p class="text-4xl font-bold text-blue-900"><?= money($balance) ?></p>
      <p class="mt-1 text-xs text-slate-400">
        <?= money((float) $project['paid_amount']) ?> paid of <?= money((float) $project['total_amount']) ?> total
      </p>
    </div>

    <?php if (!paypal_is_configured($settings)): ?>
      <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        PayPal isn't configured yet. Ask the system owner to add a Client ID/Secret in Payment Settings.
      </div>
    <?php elseif ($balance <= 0): ?>
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
        This project is fully paid. Thank you!
      </div>
    <?php else: ?>

      <?php if ($result): ?>
        <?php if ($result['ok']): ?>
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
          Payment received. Order <?= e($result['order_id']) ?>.
        </div>
        <?php else: ?>
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"><?= e($result['error']) ?></div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($balance > 0): ?>
      <form method="post" class="space-y-3">
        <?= csrf_field() ?>
        <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">
        <label class="block text-left">
          <span class="lbl">Amount to pay</span>
          <input type="number" step="0.01" min="0.01" max="<?= e((string) $balance) ?>" name="amount"
                 value="<?= e((string) $balance) ?>" class="field text-center text-lg" required>
        </label>
        <button type="submit" class="w-full rounded-lg bg-[#0070ba] px-4 py-3 text-base font-semibold text-white hover:bg-[#005ea6]">
          Pay with PayPal
        </button>
      </form>
      <?php endif; ?>

    <?php endif; ?>

    <p class="mt-6 text-xs text-slate-400">Hand this screen to the customer to complete payment.</p>
    <a href="<?= e(url('project_edit.php?project=' . $projectId)) ?>" class="mt-3 inline-block text-xs font-medium text-slate-400 hover:text-slate-600">&larr; Back to project (staff only)</a>
  </div>
</div>
</body>
</html>

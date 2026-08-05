<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $result = register_user($name, $email, $password);
        if (is_string($result)) {
            $error = $result;
        } else {
            // Seed a first system with sensible defaults so a brand-new
            // user has something to look at immediately.
            create_default_system($result, 'My First System');
            flash_set('success', 'Welcome! We set up a starter system for you.');
            redirect('dashboard.php');
        }
    }
}
?><!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign up · <?= e(APP_SHORT_NAME) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>">
</head>
<body class="flex h-full items-center justify-center bg-slate-50 px-4 py-8">
  <div class="w-full max-w-sm">
    <div class="mb-8 text-center">
      <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-blue-600 text-2xl text-white">☀</div>
      <h1 class="text-xl font-semibold text-slate-900"><?= e(APP_NAME) ?></h1>
      <p class="text-sm text-slate-500">Create your account</p>
    </div>

    <?php if ($error): ?>
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
      <?= csrf_field() ?>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700" for="name">Name</label>
        <input type="text" id="name" name="name" required autofocus
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
               value="<?= e($_POST['name'] ?? '') ?>">
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700" for="email">Email</label>
        <input type="email" id="email" name="email" required
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
               value="<?= e($_POST['email'] ?? '') ?>">
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700" for="password">Password</label>
        <input type="password" id="password" name="password" required minlength="8"
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
        <p class="mt-1 text-xs text-slate-400">At least 8 characters.</p>
      </div>
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700" for="password_confirm">Confirm password</label>
        <input type="password" id="password_confirm" name="password_confirm" required minlength="8"
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
      </div>
      <button type="submit" class="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
        Create account
      </button>
    </form>

    <p class="mt-4 text-center text-sm text-slate-500">
      Already have an account? <a href="<?= e(url('login.php')) ?>" class="font-medium text-blue-600 hover:text-blue-700">Log in</a>
    </p>
  </div>
</body>
</html>

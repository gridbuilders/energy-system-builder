<?php
/**
 * Shared page shell. Expects (optionally) before including:
 *   $pageTitle   string  - browser tab / page heading
 *   $needsChart  bool    - load Chart.js
 * Requires config.php, helpers.php, auth.php already loaded.
 */
$pageTitle = $pageTitle ?? APP_NAME;
$needsChart = $needsChart ?? false;
$user = current_user();
$currentScript = basename($_SERVER['SCRIPT_NAME']);

$navItems = [
    ['href' => 'dashboard.php', 'label' => 'Dashboard', 'icon' => 'grid'],
    ['href' => 'systems.php',   'label' => 'Systems',   'icon' => 'folder'],
    ['href' => 'real_estate.php', 'label' => 'Real Estate', 'icon' => 'home'],
    ['href' => 'microgrids.php', 'label' => 'Microgrids', 'icon' => 'network'],
    ['href' => 'projects.php', 'label' => 'Projects', 'icon' => 'clipboard'],
    ['href' => 'contacts.php', 'label' => 'Contacts', 'icon' => 'users'],
    ['href' => 'presets.php',   'label' => 'Presets',   'icon' => 'database'],
    ['href' => 'instructions.php', 'label' => 'Instructions', 'icon' => 'book'],
];
if (is_commercial_account($user)) {
    $navItems[] = ['href' => 'payment_settings.php', 'label' => 'Payments', 'icon' => 'card'];
}
$navItems[] = ['href' => 'account_settings.php', 'label' => 'Account Settings', 'icon' => 'settings'];

$icons = [
    'grid' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75h6v6h-6v-6Zm10.5 0h6v6h-6v-6Zm-10.5 10.5h6v6h-6v-6Zm10.5 0h6v6h-6v-6Z" />',
    'folder' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5A1.5 1.5 0 0 1 4.5 6h4.379a1.5 1.5 0 0 1 1.06.44l1.122 1.12a1.5 1.5 0 0 0 1.06.44H19.5A1.5 1.5 0 0 1 21 9.5v8A1.5 1.5 0 0 1 19.5 19h-15A1.5 1.5 0 0 1 3 17.5v-10Z" />',
    'database' => '<path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 1.657-3.694 3-8.25 3s-8.25-1.343-8.25-3S7.444 3.375 12 3.375s8.25 1.343 8.25 3ZM3.75 6.375v5.25c0 1.657 3.694 3 8.25 3s8.25-1.343 8.25-3v-5.25M3.75 11.625v5.25c0 1.657 3.694 3 8.25 3s8.25-1.343 8.25-3v-5.25" />',
    'book' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25a8.987 8.987 0 0 0-3-.512c-2.305 0-4.408.867-6 2.292m0-14.25v14.25" />',
    'network' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.75a1.875 1.875 0 1 0 0 3.75 1.875 1.875 0 0 0 0-3.75ZM5.25 16.5a1.875 1.875 0 1 0 0 3.75 1.875 1.875 0 0 0 0-3.75Zm13.5 0a1.875 1.875 0 1 0 0 3.75 1.875 1.875 0 0 0 0-3.75ZM12 7.5v4.5m0 0-6.108 6.108M12 12l6.108 6.108" />',
    'settings' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.241.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />',
    'clipboard' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m-7 4h8a2 2 0 0 0 2-2V7.914a2 2 0 0 0-.586-1.414l-3.914-3.914A2 2 0 0 0 12.086 2H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M9 2v3a1 1 0 0 0 1 1h3" />',
    'users' => '<path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />',
    'card' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5h-15A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Z" />',
    'home' => '<path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />',
];
?><!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= e(APP_SHORT_NAME) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        colors: {
          brand: {
            50: '#eff6ff', 100:'#dbeafe', 200:'#bfdbfe', 300:'#93c5fd', 400:'#60a5fa',
            500:'#3b82f6', 600:'#2563eb', 700:'#1d4ed8', 800:'#1e40af', 900:'#1e3a8a'
          }
        }
      }
    }
  }
</script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
<link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>?v=<?= filemtime(__DIR__ . '/../assets/app.css') ?>">
<?php if ($needsChart): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<?php endif; ?>
</head>
<body class="h-full font-sans text-slate-800" x-data="{ sidebarOpen: false }">

<div class="min-h-full flex">

  <!-- Mobile sidebar overlay -->
  <div x-show="sidebarOpen" x-cloak class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" @click="sidebarOpen = false"></div>

  <!-- Sidebar: fixed to the viewport at every breakpoint, so it never
       scrolls away with tall page content - only its own nav list (the
       middle, flex-1 section) scrolls internally if it ever overflows. -->
  <aside
    class="fixed inset-y-0 left-0 z-50 flex h-screen w-64 transform flex-col bg-slate-900 text-slate-100 transition-transform duration-200 ease-in-out lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">

    <!-- Logo header -->
    <div class="flex h-16 shrink-0 items-center gap-2 border-b border-slate-800 px-5">
      <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-500 font-bold text-white">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-atom-icon lucide-atom"><circle cx="12" cy="12" r="1"/><path d="M20.2 20.2c2.04-2.03.02-7.36-4.5-11.9-4.54-4.52-9.87-6.54-11.9-4.5-2.04 2.03-.02 7.36 4.5 11.9 4.54 4.52 9.87 6.54 11.9 4.5Z"/><path d="M15.7 15.7c4.52-4.54 6.54-9.87 4.5-11.9-2.03-2.04-7.36-.02-11.9 4.5-4.52 4.54-6.54 9.87-4.5 11.9 2.03 2.04 7.36.02 11.9-4.5Z"/></svg>
      </div>
      <div>
        <p class="text-sm font-semibold leading-tight"><?= e(APP_NAME) ?></p>
        <p class="text-xs text-slate-400 leading-tight"><?= e(APP_SHORT_NAME) ?></p>
      </div>
    </div>

    <!-- Logged-in user: first thing under the logo, its own block -->
    <?php if ($user): ?>
    <div class="shrink-0 border-b border-slate-800 px-5 py-4">
      <div class="flex items-center gap-2">
        <p class="truncate text-sm font-medium text-slate-200"><?= e($user['name']) ?></p>
        <span class="inline-flex shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide
                     <?= is_commercial_account($user) ? 'bg-brand-500/20 text-brand-300' : 'bg-slate-700 text-slate-300' ?>">
          <?= is_commercial_account($user) ? 'Commercial' : 'Standard' ?>
        </span>
      </div>
      <p class="truncate text-xs text-slate-400"><?= e($user['email']) ?></p>
      <a href="<?= e(url('logout.php')) ?>" class="mt-2 inline-block text-xs font-medium text-brand-400 hover:text-brand-300">Log out</a>
    </div>
    <?php endif; ?>

    <!-- Nav -->
    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
      <?php foreach ($navItems as $item): $active = $currentScript === $item['href']; ?>
      <a href="<?= e(url($item['href'])) ?>"
         class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition
                <?= $active ? 'bg-brand-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' ?>">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
          <?= $icons[$item['icon']] ?>
        </svg>
        <?= e($item['label']) ?>
      </a>
      <?php endforeach; ?>
    </nav>

    <!-- Builder credit -->
    <div class="shrink-0 border-t border-slate-800 px-5 py-4">
      <div class="flex items-center gap-2">
        <img src="<?= e(url('assets/app_logo.png')) ?>" alt="" class="h-7 w-7 shrink-0 rounded"
             onerror="this.style.display='none'">
        <div class="min-w-0 text-xs leading-tight text-slate-500">
          <p class="truncate">Built by <a href="<?= e(str_starts_with(OWNER_URL, 'http') ? OWNER_URL : 'https://' . OWNER_URL) ?>" target="_blank" rel="noopener"><?= e(OWNER_NAME) ?></a></p>
          <p>&copy; <?= e(date('Y')) ?> <?= e(APP_SHORT_NAME) ?></p>
        </div>
      </div>
    </div>
  </aside>

  <!-- Main column - offset by the sidebar's fixed width on lg+ -->
  <div class="flex min-h-full w-full flex-1 flex-col lg:pl-64">
    <!-- Topbar -->
    <header class="sticky top-0 z-30 flex h-16 items-center gap-4 border-b border-slate-200 bg-white px-4 sm:px-6">
      <button class="text-slate-500 lg:hidden" @click="sidebarOpen = true" aria-label="Open menu">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
        </svg>
      </button>
      <h1 class="text-lg font-semibold text-slate-900"><?= e($pageTitle) ?></h1>
    </header>

    <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
      <?php $flash = flash_get(); if ($flash): ?>
      <div class="mb-6 rounded-lg px-4 py-3 text-sm font-medium
                  <?= $flash['type'] === 'error' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' ?>">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

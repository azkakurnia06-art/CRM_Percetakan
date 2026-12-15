<?php
declare(strict_types=1);

/**
 * Shared Layout — Premium SaaS Clean (Light) & Obsidian (Dark)
 * Variabel opsional sebelum include: $pageTitle, $activeMenu
 */
$user = $user ?? require_auth();
$pdo = get_db();
$activeMenu = $activeMenu ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Dashboard';

// Hitung jumlah jadwal follow-up aktif untuk badge notifikasi di sidebar
$fuSql = "SELECT COUNT(*) AS cnt
          FROM followups f
          JOIN leads l ON l.lead_id = f.lead_id
          WHERE f.next_followup_at IS NOT NULL
            AND l.pipeline_status NOT IN ('Won', 'Lost')";
$fuParams = [];
if ($user['role'] === 'Sales') {
    $fuSql .= ' AND l.assigned_sales_id = :uid';
    $fuParams[':uid'] = (int) $user['user_id'];
}
$fuStmt = $pdo->prepare($fuSql);
$fuStmt->execute($fuParams);
$followupBadgeCount = (int) ($fuStmt->fetch()['cnt'] ?? 0);

$primaryNav = [
    ['key' => 'dashboard', 'href' => 'dashboard.php', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'badge' => 0, 'adminOnly' => false],
    ['key' => 'contacts', 'href' => 'contacts.php', 'label' => 'Contacts', 'icon' => 'users', 'badge' => 0, 'adminOnly' => false],
    ['key' => 'leads', 'href' => 'leads.php', 'label' => 'Leads', 'icon' => 'briefcase', 'badge' => 0, 'adminOnly' => false],
    ['key' => 'pipeline', 'href' => 'pipeline.php', 'label' => 'Sales Pipeline', 'icon' => 'kanban', 'badge' => 0, 'adminOnly' => false],
    ['key' => 'followups', 'href' => 'followups.php', 'label' => 'Follow-up', 'icon' => 'calendar-clock', 'badge' => $followupBadgeCount, 'adminOnly' => false],
];

$secondaryNav = [
    ['key' => 'laporan', 'href' => 'laporan.php', 'label' => 'Laporan & Analitik', 'icon' => 'bar-chart-3', 'badge' => 0, 'adminOnly' => false],
    ['key' => 'pengguna', 'href' => 'pengguna.php', 'label' => 'Manajemen Pengguna', 'icon' => 'shield', 'badge' => 0, 'adminOnly' => true],
];

$secondaryNav = array_values(array_filter(
    $secondaryNav,
    static fn(array $item): bool => !$item['adminOnly'] || $user['role'] === 'Admin'
));

$allNavItems = array_merge($primaryNav, $secondaryNav);
$firstName = explode(' ', trim((string) $user['full_name']))[0] ?: $user['full_name'];
$initials = user_initials((string) $user['full_name']);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="assets/images/logo-mark.svg?v=2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script>
    if (localStorage.getItem('cetakpro_theme') === 'dark') {
      document.documentElement.classList.add('dark');
    }
  </script>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
            mono: ['"JetBrains Mono"', 'ui-monospace', 'monospace'],
          }
        }
      }
    };
  </script>
  <link rel="stylesheet" href="assets/css/app.css?v=2">
  <script src="https://unpkg.com/lucide@latest"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body class="min-h-screen antialiased selection:bg-indigo-500/20 selection:text-indigo-700 dark:selection:text-indigo-200">

<div class="min-h-screen flex">
  <!-- Desktop Architectural SaaS Sidebar -->
  <aside id="desktop-sidebar" class="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-30 lg:flex lg:flex-col lg:w-[244px] bg-white/95 dark:bg-[#0d0f15]/95 backdrop-blur-xl border-r border-slate-200/80 dark:border-white/[0.07] transition-all duration-300">
    <!-- Ultra-thin CMYK Studio Registration Accent -->
    <div class="h-[2.5px] w-full cmyk-bar shrink-0"></div>

    <!-- Brand Header -->
    <div class="sidebar-header-inner flex items-center justify-between px-4 h-16 border-b border-slate-100 dark:border-white/[0.06] shrink-0">
      <a href="dashboard.php" class="flex items-center gap-3 min-w-0 group">
        <img src="assets/images/logo-mark.svg?v=2" alt="VellumFlow Logo" class="h-9 w-9 shrink-0 rounded-[11px] shadow-md shadow-indigo-950/15 dark:shadow-black/50 group-hover:scale-[1.04] transition-transform duration-200">
        <div class="sidebar-label min-w-0 leading-none">
          <div class="flex items-baseline">
            <span class="text-[16px] font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white">Vellum</span><span class="text-[16px] font-extrabold tracking-[-0.03em] text-indigo-600 dark:text-indigo-400">Flow</span>
          </div>
          <span class="block mt-1 text-[9.5px] font-bold uppercase tracking-[0.17em] text-slate-400 dark:text-zinc-500">Print Studio</span>
        </div>
      </a>
    </div>

    <!-- Grouped Navigation -->
    <nav class="sidebar-nav-wrap flex-1 flex flex-col gap-5 px-3 py-4 overflow-y-auto">
      <div>
        <p class="sidebar-section-title px-2.5 mb-2 text-[10px] font-bold uppercase tracking-[0.09em] text-slate-400 dark:text-zinc-500">Workspace</p>
        <div class="space-y-0.5">
          <?php foreach ($primaryNav as $item):
            $isActive = $activeMenu === $item['key'];
          ?>
            <a
              href="<?= e($item['href']) ?>"
              title="<?= e($item['label']) ?>"
              class="sidebar-link group relative flex items-center gap-3 rounded-xl px-3 py-2 text-[13px] transition-all <?= $isActive
                ? 'is-active bg-indigo-50/90 dark:bg-indigo-500/[0.14] text-indigo-700 dark:text-indigo-300 font-semibold shadow-[inset_0_0_0_1px_rgba(79,70,229,0.14)] dark:shadow-[inset_0_0_0_1px_rgba(129,140,248,0.22)]'
                : 'text-slate-600 dark:text-zinc-400 hover:bg-slate-100/80 dark:hover:bg-white/[0.045] hover:text-slate-900 dark:hover:text-zinc-100 font-medium' ?>"
            >
              <?php if ($isActive): ?>
                <span class="sidebar-label absolute left-0 top-1/2 -translate-y-1/2 h-4 w-[3px] rounded-r-full bg-indigo-600 dark:bg-indigo-400"></span>
              <?php endif; ?>
              <i data-lucide="<?= e($item['icon']) ?>" class="h-[17px] w-[17px] shrink-0 <?= $isActive ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 dark:text-zinc-500 group-hover:text-slate-700 dark:group-hover:text-zinc-300' ?> transition-colors"></i>
              <span class="sidebar-label truncate"><?= e($item['label']) ?></span>
              <?php if ($item['badge'] > 0): ?>
                <span class="sidebar-label ml-auto inline-flex items-center justify-center min-w-[20px] h-5 rounded-full bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-300 border border-rose-500/20 px-1.5 text-[10.5px] font-bold font-mono-num">
                  <?= $item['badge'] > 9 ? '9+' : $item['badge'] ?>
                </span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <p class="sidebar-section-title px-2.5 mb-2 text-[10px] font-bold uppercase tracking-[0.09em] text-slate-400 dark:text-zinc-500">Analitik &amp; Sistem</p>
        <div class="space-y-0.5">
          <?php foreach ($secondaryNav as $item):
            $isActive = $activeMenu === $item['key'];
          ?>
            <a
              href="<?= e($item['href']) ?>"
              title="<?= e($item['label']) ?>"
              class="sidebar-link group relative flex items-center gap-3 rounded-xl px-3 py-2 text-[13px] transition-all <?= $isActive
                ? 'is-active bg-indigo-50/90 dark:bg-indigo-500/[0.14] text-indigo-700 dark:text-indigo-300 font-semibold shadow-[inset_0_0_0_1px_rgba(79,70,229,0.14)] dark:shadow-[inset_0_0_0_1px_rgba(129,140,248,0.22)]'
                : 'text-slate-600 dark:text-zinc-400 hover:bg-slate-100/80 dark:hover:bg-white/[0.045] hover:text-slate-900 dark:hover:text-zinc-100 font-medium' ?>"
            >
              <?php if ($isActive): ?>
                <span class="sidebar-label absolute left-0 top-1/2 -translate-y-1/2 h-4 w-[3px] rounded-r-full bg-indigo-600 dark:bg-indigo-400"></span>
              <?php endif; ?>
              <i data-lucide="<?= e($item['icon']) ?>" class="h-[17px] w-[17px] shrink-0 <?= $isActive ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 dark:text-zinc-500 group-hover:text-slate-700 dark:group-hover:text-zinc-300' ?> transition-colors"></i>
              <span class="sidebar-label truncate"><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </nav>

    <!-- Bottom User Card + Controls -->
    <div class="px-3 py-3 border-t border-slate-100 dark:border-white/[0.06] space-y-2">
      <div class="sidebar-user-box flex items-center gap-2.5 rounded-xl bg-slate-50/90 dark:bg-white/[0.03] border border-slate-200/60 dark:border-white/[0.06] p-2">
        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-indigo-600 to-violet-600 text-[11px] font-bold text-white shadow-xs">
          <?= e($initials) ?>
        </div>
        <div class="sidebar-user-meta min-w-0 flex-1 leading-tight">
          <p class="text-xs font-bold text-slate-900 dark:text-zinc-100 truncate"><?= e($user['full_name']) ?></p>
          <p class="text-[10.5px] font-medium text-slate-400 dark:text-zinc-500 truncate"><?= e($user['role']) ?> &bull; Aktif</p>
        </div>
      </div>

      <div class="flex flex-col gap-0.5">
        <button
          type="button"
          id="sidebar-mode-toggle"
          title="Ubah Mode Sidebar (Penuh / Ikon)"
          class="sidebar-footer-btn w-full flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-slate-500 dark:text-zinc-400 hover:bg-slate-100 dark:hover:bg-white/[0.05] hover:text-slate-900 dark:hover:text-zinc-100 transition-colors cursor-pointer"
        >
          <i data-lucide="panel-left" class="h-4 w-4 shrink-0"></i>
          <span class="sidebar-label">Mode Ikon</span>
        </button>

        <a
          href="logout.php"
          title="Logout"
          class="sidebar-footer-btn w-full flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-slate-500 dark:text-zinc-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 hover:text-rose-600 dark:hover:text-rose-300 transition-colors"
        >
          <i data-lucide="log-out" class="h-4 w-4 shrink-0"></i>
          <span class="sidebar-label">Keluar</span>
        </a>
      </div>
    </div>
  </aside>

  <!-- Mobile Drawer -->
  <div id="mobile-drawer" class="fixed inset-0 z-50 lg:hidden hidden">
    <div id="mobile-backdrop" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
    <aside class="fixed inset-y-0 left-0 z-50 w-72 max-w-[84vw] bg-white dark:bg-[#0d0f15] border-r border-slate-200/80 dark:border-white/[0.08] shadow-2xl flex flex-col">
      <div class="h-[2.5px] w-full cmyk-bar"></div>
      <div class="flex items-center justify-between px-4 h-16 border-b border-slate-100 dark:border-white/[0.06]">
        <div class="flex items-center gap-2.5">
          <img src="assets/images/logo-mark.svg?v=2" alt="VellumFlow Logo" class="h-8 w-8 rounded-[9px] shadow-sm">
          <div class="leading-none">
            <span class="text-[15.5px] font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white">Vellum<span class="text-indigo-600 dark:text-indigo-400">Flow</span></span>
            <span class="block mt-0.5 text-[9px] font-bold uppercase tracking-[0.16em] text-slate-400 dark:text-zinc-500">Print Studio</span>
          </div>
        </div>
        <button id="mobile-menu-close" type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/[0.06]">
          <i data-lucide="x" class="h-5 w-5"></i>
        </button>
      </div>
      <nav class="flex-1 flex flex-col gap-1 p-3 overflow-y-auto">
        <?php foreach ($allNavItems as $item):
          $isActive = $activeMenu === $item['key'];
        ?>
          <a
            href="<?= e($item['href']) ?>"
            class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm transition-colors <?= $isActive
              ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-semibold'
              : 'text-slate-600 dark:text-zinc-400 hover:bg-slate-100 dark:hover:bg-white/[0.05]' ?>"
          >
            <i data-lucide="<?= e($item['icon']) ?>" class="h-4 w-4 shrink-0"></i>
            <span><?= e($item['label']) ?></span>
            <?php if ($item['badge'] > 0): ?>
              <span class="ml-auto rounded-full bg-rose-500/15 px-2 py-0.5 text-[11px] font-bold text-rose-600 dark:text-rose-300"><?= $item['badge'] ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="p-3 border-t border-slate-100 dark:border-white/[0.06]">
        <a href="logout.php" class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15">
          <i data-lucide="log-out" class="h-4 w-4"></i>
          <span>Keluar</span>
        </a>
      </div>
    </aside>
  </div>

  <!-- Main Content Wrapper -->
  <div id="main-wrapper" class="flex-1 flex flex-col min-w-0 lg:pl-[244px] transition-all duration-300">
    <!-- Top Header Bar (Linear/Stripe Style) -->
    <header class="sticky top-0 z-20 h-16 bg-white/80 dark:bg-[#090a0f]/80 backdrop-blur-xl border-b border-slate-200/75 dark:border-white/[0.06] px-4 sm:px-6 lg:px-8 flex items-center transition-colors">
      <div class="max-w-[1440px] w-full mx-auto flex items-center justify-between gap-3">
        <div class="flex items-center gap-3 flex-1 min-w-0">
          <button
            id="mobile-menu-open"
            type="button"
            class="lg:hidden flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-zinc-200"
            aria-label="Buka menu"
          >
            <i data-lucide="menu" class="h-4.5 w-4.5"></i>
          </button>

          <!-- Clean Breadcrumb -->
          <div class="hidden xl:flex items-center gap-2 text-xs shrink-0 mr-2">
            <span class="text-slate-400 dark:text-zinc-500 font-medium">VellumFlow</span>
            <i data-lucide="chevron-right" class="h-3.5 w-3.5 text-slate-300 dark:text-zinc-600"></i>
            <span class="font-semibold text-slate-900 dark:text-zinc-100"><?= e($pageTitle) ?></span>
          </div>

          <!-- Command-Style Global Search -->
          <div class="relative flex-1 max-w-md">
            <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400 dark:text-zinc-500"></i>
            <input
              id="global-search-input"
              type="text"
              autocomplete="off"
              placeholder="Cari contact, perusahaan, atau lead cetak..."
              class="w-full rounded-xl border border-slate-200/90 dark:border-white/[0.09] bg-slate-50/90 dark:bg-white/[0.04] pl-9 pr-14 py-2 text-xs sm:text-[13px] text-slate-800 dark:text-zinc-100 placeholder:text-slate-400 dark:placeholder:text-zinc-500 focus:bg-white dark:focus:bg-[#11131a] focus:border-indigo-500 dark:focus:border-indigo-400 focus:outline-none focus:ring-3 focus:ring-indigo-500/15 transition-all"
            >
            <kbd class="pointer-events-none hidden sm:inline-flex items-center gap-0.5 absolute right-2.5 top-1/2 -translate-y-1/2 rounded-md border border-slate-200/90 dark:border-white/[0.1] bg-white dark:bg-white/[0.06] px-1.5 py-0.5 text-[10px] font-mono font-semibold text-slate-400 dark:text-zinc-400">
              ⌘K
            </kbd>
            <div id="global-search-dropdown" class="hidden absolute left-0 right-0 top-full mt-2 rounded-2xl border border-slate-200/90 dark:border-white/[0.1] bg-white dark:bg-[#141720] shadow-2xl shadow-slate-900/10 dark:shadow-black/60 overflow-hidden z-50"></div>
          </div>
        </div>

        <!-- Right Controls -->
        <div class="flex items-center gap-2 shrink-0">
          <!-- Quick Add Lead -->
          <a
            href="leads.php?new=1"
            class="hidden sm:inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-3 py-2 text-xs font-semibold text-white shadow-xs shadow-indigo-600/20 transition-all"
          >
            <i data-lucide="plus" class="h-3.5 w-3.5"></i>
            <span>Lead Baru</span>
          </a>

          <!-- Light / Obsidian Theme Switch -->
          <button
            id="theme-toggle-btn"
            type="button"
            title="Ganti Light Mode / Obsidian Dark Mode"
            class="relative inline-flex h-8 w-[54px] items-center rounded-full border border-slate-200/90 dark:border-white/[0.1] bg-slate-100 dark:bg-white/[0.06] p-0.5 transition-colors cursor-pointer"
          >
            <span id="theme-toggle-knob" class="flex h-6 w-6 items-center justify-center rounded-full bg-white dark:bg-indigo-500 text-amber-500 dark:text-white transition-transform duration-300 shadow-xs">
              <i data-lucide="sun" class="h-3.5 w-3.5 block dark:hidden"></i>
              <i data-lucide="moon" class="h-3.5 w-3.5 hidden dark:block"></i>
            </span>
          </button>

          <!-- Follow-up Notification Bell -->
          <a
            href="followups.php"
            title="Jadwal Follow-up"
            class="relative flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200/80 dark:border-white/[0.08] bg-white dark:bg-white/[0.03] text-slate-600 dark:text-zinc-300 hover:bg-slate-50 dark:hover:bg-white/[0.07] hover:text-indigo-600 dark:hover:text-indigo-300 transition-colors"
          >
            <i data-lucide="bell" class="h-4 w-4"></i>
            <?php if ($followupBadgeCount > 0): ?>
              <span class="absolute top-2 right-2 flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-rose-500"></span>
              </span>
            <?php endif; ?>
          </a>

          <!-- Compact Profile Pill -->
          <div class="hidden md:flex items-center gap-2 rounded-xl border border-slate-200/80 dark:border-white/[0.08] bg-white dark:bg-white/[0.03] pl-1.5 pr-2.5 py-1">
            <div class="flex h-6 w-6 items-center justify-center rounded-lg bg-slate-900 dark:bg-indigo-500 text-[10px] font-bold text-white">
              <?= e($initials) ?>
            </div>
            <span class="text-xs font-semibold text-slate-700 dark:text-zinc-200"><?= e($firstName) ?></span>
          </div>
        </div>
      </div>
    </header>

    <main class="flex-1 px-4 sm:px-6 lg:px-8 py-6 max-w-[1440px] w-full mx-auto crm-animate-in">

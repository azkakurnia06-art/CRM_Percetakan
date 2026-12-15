<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$identifier = 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            $error = 'Username/email dan password wajib diisi.';
        } else {
            $pdo = get_db();
            $stmt = $pdo->prepare(
                'SELECT user_id, full_name, username, email, password_hash, role, account_status
                 FROM users
                 WHERE LOWER(username) = LOWER(:id1) OR LOWER(email) = LOWER(:id2)
                 LIMIT 1'
            );
            $stmt->execute([':id1' => $identifier, ':id2' => $identifier]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                $error = 'Username/email atau password salah.';
            } elseif ($user['account_status'] !== 'aktif') {
                $error = 'Akun Anda berstatus nonaktif. Silakan hubungi Admin untuk mengaktifkan kembali.';
            } else {
                $upd = $pdo->prepare('UPDATE users SET last_login = NOW(), updated_at = NOW() WHERE user_id = :id');
                $upd->execute([':id' => (int) $user['user_id']]);

                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                set_flash('success', 'Selamat datang, ' . $user['full_name'] . '!', 'Anda masuk sebagai ' . $user['role'] . '.');
                redirect('dashboard.php');
            }
        }
    }
}

$demoAccounts = [
    ['label' => 'Budi Santoso', 'sub' => 'admin', 'id' => 'admin', 'badge' => 'Admin', 'dot' => 'bg-indigo-500'],
    ['label' => 'Rina Kusuma', 'sub' => 'rina.sales', 'id' => 'rina.sales', 'badge' => 'Sales', 'dot' => 'bg-cyan-500'],
    ['label' => 'Dimas Pratama', 'sub' => 'dimas.sales', 'id' => 'dimas.sales', 'badge' => 'Sales', 'dot' => 'bg-emerald-500'],
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="assets/images/logo-mark.svg?v=2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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
  <script src="https://unpkg.com/lucide@latest"></script>
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    .cmyk-bar {
      background: linear-gradient(90deg, #06b6d4 0%, #06b6d4 25%, #ec4899 25%, #ec4899 50%, #f59e0b 50%, #f59e0b 75%, #6366f1 75%, #6366f1 100%);
    }
    .grid-dots {
      background-image: radial-gradient(rgba(255, 255, 255, 0.1) 1px, transparent 1px);
      background-size: 24px 24px;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col lg:flex-row bg-[#f8fafc] dark:bg-[#090a0f] text-slate-900 dark:text-zinc-100 antialiased">

  <!-- Left Obsidian Architectural Showcase -->
  <div class="relative lg:w-[52%] bg-[#090a0f] text-white p-8 sm:p-12 lg:p-14 flex flex-col justify-between overflow-hidden border-b lg:border-b-0 lg:border-r border-white/[0.08]">
    <!-- Subtle CMYK top hairline -->
    <div class="absolute top-0 inset-x-0 h-[3px] cmyk-bar z-20"></div>
    <!-- Ambient studio glows + subtle dot grid + workshop photo -->
    <img src="assets/images/printing-hero.jpg" alt="Workshop Percetakan" class="absolute inset-0 h-full w-full object-cover opacity-[0.12] mix-blend-luminosity">
    <div class="absolute inset-0 grid-dots opacity-50"></div>
    <div class="pointer-events-none absolute -top-24 -left-24 h-80 w-80 rounded-full bg-indigo-600/25 blur-3xl"></div>
    <div class="pointer-events-none absolute bottom-12 right-0 h-72 w-72 rounded-full bg-cyan-500/15 blur-3xl"></div>
    <div class="pointer-events-none absolute top-1/2 left-1/2 -translate-x-1/2 h-64 w-64 rounded-full bg-pink-500/10 blur-3xl"></div>

    <!-- Brand Lockup -->
    <div class="relative z-10 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <img src="assets/images/logo-mark.svg?v=2" alt="VellumFlow Logo" class="h-10 w-10 rounded-[12px] shadow-lg shadow-black/50">
        <div class="leading-none">
          <div class="flex items-baseline">
            <span class="text-[19px] font-extrabold tracking-[-0.03em] text-white">Vellum</span><span class="text-[19px] font-extrabold tracking-[-0.03em] text-indigo-400">Flow</span>
          </div>
          <span class="block mt-1 text-[10px] font-bold uppercase tracking-[0.18em] text-zinc-400">Print Studio</span>
        </div>
      </div>

      <span class="hidden sm:inline-flex items-center gap-1.5 rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-[11px] font-medium text-zinc-300">
        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
        v2.0 Printing Studio
      </span>
    </div>

    <!-- Hero Headline + Bento Preview -->
    <div class="relative z-10 my-10 lg:my-0 max-w-xl">
      <div class="inline-flex items-center gap-2 rounded-full border border-indigo-400/25 bg-indigo-500/10 px-3 py-1 text-[11px] font-semibold text-indigo-300">
        <i data-lucide="sparkles" class="h-3 w-3"></i>
        <span>Mini CRM Percetakan • Multi-Role RBAC</span>
      </div>

      <h1 class="mt-5 text-3xl sm:text-[40px] font-extrabold tracking-[-0.03em] leading-[1.12] text-white">
        Kelola order cetak, follow-up, dan pipeline dengan presisi.
      </h1>
      <p class="mt-4 text-sm sm:text-[15px] text-zinc-400 leading-relaxed">
        Dirancang khusus untuk studio offset, digital printing, dan kemasan custom—dari prospek pertama hingga konversi otomatis menjadi Customer aktif.
      </p>

      <!-- Sleek Floating Mini-Preview Card -->
      <div class="mt-8 rounded-2xl border border-white/[0.09] bg-white/[0.03] backdrop-blur-md p-4 shadow-2xl">
        <div class="flex items-center justify-between border-b border-white/[0.07] pb-3 mb-3.5">
          <div class="flex items-center gap-2">
            <span class="h-2 w-2 rounded-full bg-rose-400/80"></span>
            <span class="h-2 w-2 rounded-full bg-amber-400/80"></span>
            <span class="h-2 w-2 rounded-full bg-emerald-400/80"></span>
            <span class="ml-2 text-[11px] font-mono text-zinc-400">pipeline.vellumflow.id</span>
          </div>
          <span class="rounded-full bg-emerald-500/15 border border-emerald-500/25 px-2 py-0.5 text-[10px] font-semibold text-emerald-300">
            Auto-Convert Won → Customer
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <?php foreach ([
            ['icon' => 'users', 'color' => 'text-cyan-400', 'title' => 'Master Contact', 'desc' => 'Data klien terpusat tanpa duplikasi'],
            ['icon' => 'kanban', 'color' => 'text-indigo-400', 'title' => '5-Stage Pipeline', 'desc' => 'New → Contacted → Qualified → Won/Lost'],
            ['icon' => 'calendar-clock', 'color' => 'text-amber-400', 'title' => 'Jadwal Follow-up', 'desc' => 'Kalender pengingat & auto-status'],
            ['icon' => 'file-spreadsheet', 'color' => 'text-emerald-400', 'title' => 'Analitik & CSV', 'desc' => 'Grafik omzet real-time siap Excel'],
          ] as $feat): ?>
            <div class="flex items-start gap-2.5 rounded-xl border border-white/[0.06] bg-white/[0.025] p-3">
              <i data-lucide="<?= e($feat['icon']) ?>" class="h-4 w-4 <?= $feat['color'] ?> shrink-0 mt-0.5"></i>
              <div class="min-w-0">
                <p class="text-xs font-semibold text-zinc-100"><?= e($feat['title']) ?></p>
                <p class="text-[11px] text-zinc-400 mt-0.5 leading-snug"><?= e($feat['desc']) ?></p>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="relative z-10 flex items-center justify-between text-[11px] text-zinc-500">
      <span>PHP 8 Native • PDO MySQL • Tailwind CSS • Chart.js</span>
      <span class="hidden sm:inline font-mono">VellumFlow Print Studio</span>
    </div>
  </div>

  <!-- Right Clean Sign-in Panel -->
  <div class="relative flex-1 flex items-center justify-center p-6 sm:p-10">
    <!-- Subtle Theme Toggle -->
    <button
      id="login-theme-btn"
      type="button"
      title="Ganti Light / Dark Mode"
      class="absolute top-5 right-5 flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 dark:border-white/[0.09] bg-white dark:bg-[#11131a] text-slate-500 dark:text-zinc-300 hover:text-indigo-600 dark:hover:text-indigo-400 shadow-xs transition-colors cursor-pointer"
    >
      <i data-lucide="moon" class="h-4 w-4 block dark:hidden"></i>
      <i data-lucide="sun" class="h-4 w-4 hidden dark:block"></i>
    </button>

    <div class="w-full max-w-[420px]">
      <div class="rounded-2xl bg-white dark:bg-[#11131a] p-7 sm:p-8 border border-slate-200/80 dark:border-white/[0.08] shadow-xl shadow-slate-900/[0.04] dark:shadow-black/50">
        <div>
          <p class="text-[11px] font-bold uppercase tracking-[0.08em] text-indigo-600 dark:text-indigo-400">Workspace Access</p>
          <h2 class="mt-1 text-2xl font-extrabold tracking-[-0.02em] text-slate-900 dark:text-white">Masuk ke VellumFlow</h2>
          <p class="mt-1.5 text-[13px] text-slate-500 dark:text-zinc-400">Gunakan akun Admin atau Sales Anda untuk melanjutkan.</p>
        </div>

        <?php if ($error !== ''): ?>
          <div class="mt-5 flex items-start gap-2.5 rounded-xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 px-3.5 py-3 text-xs text-rose-700 dark:text-rose-300 font-medium">
            <i data-lucide="alert-circle" class="h-4 w-4 shrink-0 mt-0.5"></i>
            <span><?= e($error) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="mt-6 space-y-4">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <div>
            <label for="identifier" class="block text-xs font-semibold text-slate-700 dark:text-zinc-300 mb-1.5">
              Username atau Email
            </label>
            <div class="relative">
              <i data-lucide="user" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 dark:text-zinc-500"></i>
              <input
                id="identifier"
                name="identifier"
                type="text"
                required
                value="<?= e($identifier) ?>"
                placeholder="admin atau rina@cetakpro.id"
                class="w-full rounded-xl border border-slate-200 dark:border-white/[0.1] bg-slate-50/60 dark:bg-[#0b0d13] pl-10 pr-4 py-2.5 text-sm text-slate-900 dark:text-zinc-100 placeholder:text-slate-400 dark:placeholder:text-zinc-500 focus:bg-white dark:focus:bg-[#0b0d13] focus:border-indigo-500 dark:focus:border-indigo-400 focus:outline-none focus:ring-3 focus:ring-indigo-500/15 transition-all"
              >
            </div>
          </div>

          <div>
            <label for="password" class="block text-xs font-semibold text-slate-700 dark:text-zinc-300 mb-1.5">
              Password
            </label>
            <div class="relative">
              <i data-lucide="lock" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 dark:text-zinc-500"></i>
              <input
                id="password"
                name="password"
                type="password"
                required
                value="password123"
                placeholder="Masukkan password"
                class="w-full rounded-xl border border-slate-200 dark:border-white/[0.1] bg-slate-50/60 dark:bg-[#0b0d13] pl-10 pr-10 py-2.5 text-sm text-slate-900 dark:text-zinc-100 placeholder:text-slate-400 dark:placeholder:text-zinc-500 focus:bg-white dark:focus:bg-[#0b0d13] focus:border-indigo-500 dark:focus:border-indigo-400 focus:outline-none focus:ring-3 focus:ring-indigo-500/15 transition-all"
              >
              <button
                type="button"
                id="toggle-pass-btn"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-zinc-200 cursor-pointer"
                aria-label="Tampilkan password"
              >
                <i data-lucide="eye" class="h-4 w-4"></i>
              </button>
            </div>
          </div>

          <button
            type="submit"
            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-indigo-600/25 transition-all cursor-pointer mt-1"
          >
            <span>Masuk ke Workspace</span>
            <i data-lucide="arrow-right" class="h-4 w-4"></i>
          </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-100 dark:border-white/[0.07]">
          <div class="flex items-center justify-between mb-2.5">
            <p class="text-[11px] font-bold uppercase tracking-[0.06em] text-slate-400 dark:text-zinc-500">Akun Demo Cepat</p>
            <span class="font-mono text-[10.5px] text-slate-400 dark:text-zinc-500">pass: password123</span>
          </div>
          <div class="space-y-1.5">
            <?php foreach ($demoAccounts as $acc): ?>
              <button
                type="button"
                onclick="document.getElementById('identifier').value='<?= e($acc['id']) ?>'; document.getElementById('password').value='password123';"
                class="w-full flex items-center justify-between rounded-xl border border-slate-200/80 dark:border-white/[0.07] bg-slate-50/70 dark:bg-white/[0.02] hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/40 dark:hover:bg-indigo-500/[0.08] px-3 py-2 text-left transition-all cursor-pointer group"
              >
                <div class="flex items-center gap-2.5 min-w-0">
                  <span class="h-2 w-2 rounded-full <?= $acc['dot'] ?> shrink-0"></span>
                  <span class="text-xs font-semibold text-slate-800 dark:text-zinc-200 truncate"><?= e($acc['label']) ?></span>
                  <span class="font-mono text-[11px] text-slate-400 dark:text-zinc-500 truncate"><?= e($acc['sub']) ?></span>
                </div>
                <span class="rounded-md bg-white dark:bg-white/[0.06] border border-slate-200/80 dark:border-white/[0.08] px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:text-zinc-300 shrink-0 group-hover:text-indigo-600 dark:group-hover:text-indigo-300"><?= e($acc['badge']) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    if (window.lucide) lucide.createIcons();
    const themeBtn = document.getElementById('login-theme-btn');
    if (themeBtn) {
      themeBtn.addEventListener('click', () => {
        const next = !document.documentElement.classList.contains('dark');
        document.documentElement.classList.toggle('dark', next);
        localStorage.setItem('cetakpro_theme', next ? 'dark' : 'light');
      });
    }
    const passBtn = document.getElementById('toggle-pass-btn');
    const passInput = document.getElementById('password');
    if (passBtn && passInput) {
      passBtn.addEventListener('click', () => {
        passInput.type = passInput.type === 'password' ? 'text' : 'password';
      });
    }
  </script>
</body>
</html>

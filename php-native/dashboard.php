<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$pdo = get_db();
$isSales = $user['role'] === 'Sales';
$salesParams = $isSales ? [':uid' => (int) $user['user_id']] : [];
$contactWhere = $isSales ? 'WHERE assigned_sales_id = :uid' : '';
$leadWhere = $isSales ? 'WHERE l.assigned_sales_id = :uid' : '';

// 1. Contact KPI
$cStmt = $pdo->prepare(
    "SELECT
      COUNT(*) AS total_contacts,
      SUM(CASE WHEN lifecycle_status = 'Prospect' THEN 1 ELSE 0 END) AS total_prospects,
      SUM(CASE WHEN lifecycle_status = 'Customer' THEN 1 ELSE 0 END) AS total_customers
     FROM contacts {$contactWhere}"
);
$cStmt->execute($salesParams);
$cStats = $cStmt->fetch() ?: ['total_contacts' => 0, 'total_prospects' => 0, 'total_customers' => 0];

// 2. Pipeline summary
$pStmt = $pdo->prepare(
    "SELECT pipeline_status AS status, COUNT(*) AS cnt, COALESCE(SUM(estimated_value), 0) AS total_value
     FROM leads l {$leadWhere}
     GROUP BY pipeline_status"
);
$pStmt->execute($salesParams);
$pMap = [];
foreach ($pStmt->fetchAll() as $row) {
    $pMap[$row['status']] = [
        'count' => (int) $row['cnt'],
        'total_value' => (float) $row['total_value'],
    ];
}

$pipeline = [];
foreach (PIPELINE_STATUSES as $st) {
    $pipeline[$st] = $pMap[$st] ?? ['count' => 0, 'total_value' => 0.0];
}

$totalLeads = array_sum(array_column($pipeline, 'count'));
$wonLeads = $pipeline['Won']['count'];
$lostLeads = $pipeline['Lost']['count'];
$activeLeads = $pipeline['New']['count'] + $pipeline['Contacted']['count'] + $pipeline['Qualified']['count'];
$wonValue = $pipeline['Won']['total_value'];
$pipelineValue = $pipeline['New']['total_value'] + $pipeline['Contacted']['total_value'] + $pipeline['Qualified']['total_value'];
$closedLeads = $wonLeads + $lostLeads;
$winRate = $closedLeads > 0 ? (int) round(($wonLeads / $closedLeads) * 100) : 0;

// 3. Upcoming follow-ups
$fuSql = "SELECT f.*, l.lead_code, l.lead_title, l.pipeline_status, c.contact_person, c.company_name
          FROM followups f
          JOIN leads l ON l.lead_id = f.lead_id
          JOIN contacts c ON c.contact_id = l.contact_id
          WHERE f.next_followup_at IS NOT NULL
            AND l.pipeline_status NOT IN ('Won', 'Lost')
            " . ($isSales ? 'AND l.assigned_sales_id = :uid' : '') . "
          ORDER BY f.next_followup_at ASC
          LIMIT 12";
$fuStmt = $pdo->prepare($fuSql);
$fuStmt->execute($salesParams);
$upcomingFollowups = $fuStmt->fetchAll();

$nowTs = time();
$overdueCount = 0;
$followupDates = [];
foreach ($upcomingFollowups as $f) {
    $ts = strtotime((string) $f['next_followup_at']);
    if ($ts !== false) {
        if ($ts < $nowTs) {
            $overdueCount++;
        }
        $followupDates[date('Y-m-d', $ts)] = true;
    }
}

// 4. Top Clients by order value
$tcStmt = $pdo->prepare(
    "SELECT c.contact_id, COALESCE(c.company_name, c.contact_person) AS display_name,
            COALESCE(SUM(CASE WHEN l.pipeline_status != 'Lost' THEN l.estimated_value ELSE 0 END), 0) AS total_value
     FROM contacts c
     JOIN leads l ON l.contact_id = c.contact_id
     {$leadWhere}
     GROUP BY c.contact_id, display_name
     ORDER BY total_value DESC
     LIMIT 5"
);
$tcStmt->execute($salesParams);
$topClients = $tcStmt->fetchAll();
$maxClientValue = max(1.0, ...array_map(static fn($r) => (float) $r['total_value'], $topClients ?: [['total_value' => 1]]));

// 5. Top Printing Services
$tsStmt = $pdo->prepare(
    "SELECT l.product_or_service, COUNT(*) AS total_leads, COALESCE(SUM(l.estimated_value), 0) AS total_value
     FROM leads l {$leadWhere}
     GROUP BY l.product_or_service
     ORDER BY total_leads DESC, total_value DESC
     LIMIT 4"
);
$tsStmt->execute($salesParams);
$topServices = $tsStmt->fetchAll();

// 6. 6-Week Trend (Pipeline vs Won)
$trStmt = $pdo->prepare("SELECT estimated_value, pipeline_status, created_at, closed_at FROM leads l {$leadWhere}");
$trStmt->execute($salesParams);
$allLeadsTrend = $trStmt->fetchAll();

$weekLabels = ['Mgg-5', 'Mgg-4', 'Mgg-3', 'Mgg-2', 'Mgg-1', 'Minggu Ini'];
$buckets = [];
for ($i = 5; $i >= 0; $i--) {
    $endTs = strtotime("today 23:59:59 -{$i} week");
    $startTs = strtotime('-6 day 00:00:00', $endTs);
    $buckets[] = [
        'label' => $weekLabels[5 - $i],
        'start' => $startTs,
        'end' => $endTs,
        'pipeline_value' => 0.0,
        'won_value' => 0.0,
    ];
}

foreach ($allLeadsTrend as $lt) {
    $val = (float) $lt['estimated_value'];
    $createdTs = strtotime((string) $lt['created_at']);
    if ($createdTs !== false && $lt['pipeline_status'] !== 'Lost') {
        $placed = false;
        foreach ($buckets as &$b) {
            if ($createdTs >= $b['start'] && $createdTs <= $b['end']) {
                $b['pipeline_value'] += $val;
                $placed = true;
                break;
            }
        }
        unset($b);
        if (!$placed) {
            $idx = $createdTs < $buckets[0]['start'] ? 0 : count($buckets) - 1;
            $buckets[$idx]['pipeline_value'] += $val;
        }
    }
    if ($lt['pipeline_status'] === 'Won') {
        $wonTs = strtotime((string) ($lt['closed_at'] ?: $lt['created_at']));
        if ($wonTs !== false) {
            $placed = false;
            foreach ($buckets as &$b) {
                if ($wonTs >= $b['start'] && $wonTs <= $b['end']) {
                    $b['won_value'] += $val;
                    $placed = true;
                    break;
                }
            }
            unset($b);
            if (!$placed) {
                $idx = $wonTs < $buckets[0]['start'] ? 0 : count($buckets) - 1;
                $buckets[$idx]['won_value'] += $val;
            }
        }
    }
}

$peakPipeline = max(0.0, ...array_column($buckets, 'pipeline_value'));
$peakWon = max(0.0, ...array_column($buckets, 'won_value'));

// 7-day calendar strip (-1 to +5 days)
$dayShort = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$monthLong = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$monthShort = [1 => 'JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'];
$weekDays = [];
for ($offset = -1; $offset <= 5; $offset++) {
    $ts = strtotime(($offset >= 0 ? '+' : '') . $offset . ' day');
    $weekDays[] = [
        'key' => date('Y-m-d', $ts),
        'dayName' => $dayShort[(int) date('w', $ts)],
        'dateNum' => date('j', $ts),
        'isToday' => $offset === 0,
        'hasEvents' => isset($followupDates[date('Y-m-d', $ts)]),
    ];
}

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require_once __DIR__ . '/includes/layout_start.php';

$initials = user_initials((string) $user['full_name']);
$safeTotalLeads = max($totalLeads, 1);
$serviceColors = ['#6366f1', '#06b6d4', '#f59e0b', '#10b981'];
$channelDots = ['WhatsApp' => '#10b981', 'Phone' => '#6366f1', 'Email' => '#a855f7', 'Meeting' => '#f59e0b'];
?>

<div class="space-y-6">
  <!-- TOP EXECUTIVE HEADER BAR -->
  <section class="relative overflow-hidden rounded-2xl saas-card p-6 sm:p-7">
    <!-- Subtle ambient aura + CMYK accent -->
    <div class="pointer-events-none absolute top-0 inset-x-0 h-[2px] cmyk-bar opacity-80"></div>
    <div class="pointer-events-none absolute -right-24 -top-24 h-64 w-64 rounded-full bg-indigo-500/[0.07] dark:bg-indigo-500/[0.14] blur-3xl"></div>
    <div class="pointer-events-none absolute right-48 -bottom-24 h-52 w-52 rounded-full bg-cyan-500/[0.07] dark:bg-cyan-500/[0.10] blur-3xl"></div>

    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
      <div class="max-w-xl">
        <div class="inline-flex items-center gap-2 rounded-full border border-slate-200/80 dark:border-white/[0.09] bg-slate-50/90 dark:bg-white/[0.04] px-3 py-1 text-[11px] font-semibold text-slate-600 dark:text-zinc-300">
          <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
          <span id="live-clock" class="font-mono-num"><?= e($dayShort[(int) date('w')] . ', ' . date('d') . ' ' . $monthShort[(int) date('n')] . ' ' . date('Y') . ' • ' . date('H:i') . ' WIB') ?></span>
        </div>

        <h1 class="mt-3.5 text-2xl sm:text-[28px] font-extrabold tracking-[-0.025em] text-slate-900 dark:text-white leading-tight">
          Selamat datang, <?= e($user['full_name']) ?>
        </h1>
        <p class="mt-1.5 text-[13.5px] text-slate-500 dark:text-zinc-400 leading-relaxed">
          Ringkasan real-time peluang order percetakan, performa omzet, dan jadwal follow-up <?= $isSales ? 'Anda' : 'tim VellumFlow Print Studio' ?>.
        </p>

        <div class="mt-5 flex flex-wrap items-center gap-2.5">
          <a href="leads.php?new=1" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2.5 text-xs sm:text-[13px] font-semibold text-white shadow-sm shadow-indigo-600/20 transition-all">
            <i data-lucide="plus" class="h-4 w-4"></i>
            <span>Tambah Lead Cetak</span>
          </a>
          <a href="pipeline.php" class="inline-flex items-center gap-2 rounded-xl border border-slate-200/90 dark:border-white/[0.1] bg-white dark:bg-white/[0.04] hover:bg-slate-50 dark:hover:bg-white/[0.08] px-4 py-2.5 text-xs sm:text-[13px] font-semibold text-slate-700 dark:text-zinc-200 transition-all">
            <i data-lucide="kanban" class="h-4 w-4 text-slate-400 dark:text-zinc-400"></i>
            <span>Buka Pipeline</span>
          </a>
          <a href="laporan.php" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-500 dark:text-zinc-400 hover:text-indigo-600 dark:hover:text-indigo-300 transition-colors">
            <span>Analitik &amp; Export</span>
            <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i>
          </a>
        </div>
      </div>

      <!-- 2 Clean Metric Highlight Tiles -->
      <div class="grid grid-cols-2 lg:w-[340px] gap-3 shrink-0">
        <div class="rounded-xl border border-slate-200/80 dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.03] p-4">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-zinc-400">Potensi Aktif</span>
            <i data-lucide="briefcase" class="h-3.5 w-3.5 text-indigo-500 dark:text-indigo-400"></i>
          </div>
          <p class="mt-2 text-lg font-extrabold tracking-tight text-slate-900 dark:text-white tabular-nums truncate"><?= format_short_rupiah($pipelineValue) ?></p>
          <p class="mt-1 text-[11px] font-medium text-slate-400 dark:text-zinc-500"><?= $activeLeads ?> lead berjalan</p>
        </div>

        <div class="rounded-xl border border-slate-200/80 dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.03] p-4">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-zinc-400">Win Rate</span>
            <i data-lucide="trophy" class="h-3.5 w-3.5 text-amber-500"></i>
          </div>
          <p class="mt-2 text-lg font-extrabold tracking-tight text-slate-900 dark:text-white tabular-nums"><?= $winRate ?>%</p>
          <p class="mt-1 text-[11px] font-medium text-slate-400 dark:text-zinc-500"><?= $wonLeads ?> dari <?= $totalLeads ?> total lead</p>
        </div>
      </div>
    </div>
  </section>

  <!-- 4 CRISP SAAS KPI CARDS -->
  <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <!-- Total Contact -->
    <a href="contacts.php" class="saas-card saas-card-interactive rounded-2xl p-5 flex flex-col justify-between group">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold text-slate-500 dark:text-zinc-400">Total Contact</span>
        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400">
          <i data-lucide="users" class="h-4 w-4"></i>
        </div>
      </div>
      <div class="mt-3 flex items-end justify-between gap-3">
        <div>
          <p class="text-[28px] font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white leading-none tabular-nums"><?= (int) $cStats['total_contacts'] ?></p>
          <p class="mt-1.5 text-[11.5px] font-medium text-slate-400 dark:text-zinc-500">
            <span class="text-emerald-600 dark:text-emerald-400 font-semibold"><?= (int) $cStats['total_customers'] ?> Customer</span>
            &bull; <?= (int) $cStats['total_prospects'] ?> Prospect
          </p>
        </div>
        <svg viewBox="0 0 64 28" class="h-7 w-16 shrink-0 opacity-80"><path d="M2 22 C 14 22, 20 8, 32 13 C 42 17, 48 6, 62 9" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round"/><circle cx="62" cy="9" r="2.5" fill="#6366f1"/></svg>
      </div>
    </a>

    <!-- Lead Aktif -->
    <a href="leads.php" class="saas-card saas-card-interactive rounded-2xl p-5 flex flex-col justify-between group">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold text-slate-500 dark:text-zinc-400">Lead Aktif</span>
        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-50 dark:bg-cyan-500/15 text-cyan-600 dark:text-cyan-400">
          <i data-lucide="layers" class="h-4 w-4"></i>
        </div>
      </div>
      <div class="mt-3 flex items-end justify-between gap-3">
        <div>
          <p class="text-[28px] font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white leading-none tabular-nums"><?= $activeLeads ?></p>
          <p class="mt-1.5 text-[11.5px] font-medium text-slate-400 dark:text-zinc-500">
            Nilai <span class="text-cyan-600 dark:text-cyan-400 font-semibold tabular-nums"><?= format_short_rupiah($pipelineValue) ?></span>
          </p>
        </div>
        <svg viewBox="0 0 64 28" class="h-7 w-16 shrink-0 opacity-80"><path d="M2 24 C 14 19, 24 23, 35 14 C 45 7, 52 9, 62 4" fill="none" stroke="#06b6d4" stroke-width="2" stroke-linecap="round"/><circle cx="62" cy="4" r="2.5" fill="#06b6d4"/></svg>
      </div>
    </a>

    <!-- Deal Won -->
    <a href="pipeline.php?status=Won" class="saas-card saas-card-interactive rounded-2xl p-5 flex flex-col justify-between group">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold text-slate-500 dark:text-zinc-400">Deal Won</span>
        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
          <i data-lucide="check-circle-2" class="h-4 w-4"></i>
        </div>
      </div>
      <div class="mt-3 flex items-end justify-between gap-3">
        <div>
          <p class="text-[28px] font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white leading-none tabular-nums"><?= $wonLeads ?></p>
          <p class="mt-1.5 text-[11.5px] font-medium text-slate-400 dark:text-zinc-500">
            Omzet <span class="text-emerald-600 dark:text-emerald-400 font-semibold tabular-nums"><?= format_short_rupiah($wonValue) ?></span>
          </p>
        </div>
        <svg viewBox="0 0 64 28" class="h-7 w-16 shrink-0 opacity-80"><path d="M2 20 C 16 12, 26 22, 38 11 C 48 5, 54 8, 62 6" fill="none" stroke="#10b981" stroke-width="2" stroke-linecap="round"/><circle cx="62" cy="6" r="2.5" fill="#10b981"/></svg>
      </div>
    </a>

    <!-- Perlu Perhatian (Lost & Overdue) -->
    <a href="<?= $overdueCount > 0 ? 'followups.php' : 'laporan.php' ?>" class="saas-card saas-card-interactive rounded-2xl p-5 flex flex-col justify-between border-amber-200/80 dark:border-amber-500/20 bg-gradient-to-br from-white to-amber-50/40 dark:from-[#11131a] dark:to-amber-500/[0.04] group">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold text-amber-700 dark:text-amber-300">Perlu Perhatian</span>
        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-100/80 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400">
          <i data-lucide="alert-triangle" class="h-4 w-4"></i>
        </div>
      </div>
      <div class="mt-3 flex items-end justify-between gap-3">
        <div>
          <p class="text-[28px] font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white leading-none tabular-nums"><?= $lostLeads ?></p>
          <p class="mt-1.5 text-[11.5px] font-semibold <?= $overdueCount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-amber-700/80 dark:text-amber-300/80' ?>">
            <?= $overdueCount > 0 ? $overdueCount . ' follow-up lewat jadwal' : 'Deal Lost tersimpan' ?>
          </p>
        </div>
        <span class="inline-flex items-center gap-1 rounded-lg bg-amber-100/70 dark:bg-amber-500/15 px-2 py-1 text-[10.5px] font-bold text-amber-800 dark:text-amber-300 group-hover:translate-x-0.5 transition-transform">
          Tinjau
          <i data-lucide="arrow-right" class="h-3 w-3"></i>
        </span>
      </div>
    </a>
  </section>

  <!-- MAIN ANALYTICS + RIGHT RAIL GRID -->
  <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
    <!-- LEFT MAIN AREA (8 COLS) -->
    <div class="xl:col-span-8 space-y-6">
      <!-- SMOOTH DUAL-AREA CHART -->
      <section class="saas-card rounded-2xl p-5 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
          <div>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white tracking-tight">Tren Potensi Pipeline vs Omzet Won</h2>
            <p class="text-xs text-slate-400 dark:text-zinc-500 mt-0.5">Perbandingan nilai order 6 minggu terakhir</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200/80 dark:border-white/[0.08] bg-slate-50/80 dark:bg-white/[0.03] px-2.5 py-1 text-[11px] font-semibold text-slate-700 dark:text-zinc-300 tabular-nums">
              <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
              Puncak Pipeline: <strong class="text-slate-900 dark:text-white"><?= format_short_rupiah($peakPipeline) ?></strong>
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200/80 dark:border-white/[0.08] bg-slate-50/80 dark:bg-white/[0.03] px-2.5 py-1 text-[11px] font-semibold text-slate-700 dark:text-zinc-300 tabular-nums">
              <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
              Puncak Won: <strong class="text-slate-900 dark:text-white"><?= format_short_rupiah($peakWon) ?></strong>
            </span>
          </div>
        </div>
        <div class="h-60 w-full relative">
          <canvas id="trendAreaChart"></canvas>
        </div>
      </section>

      <!-- BOTTOM 2-COLUMN ROW -->
      <section class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Pipeline Donut -->
        <div class="saas-card rounded-2xl p-5 sm:p-6 flex flex-col justify-between">
          <div class="flex items-center justify-between mb-5">
            <div>
              <h3 class="text-sm font-bold text-slate-900 dark:text-white">Distribusi Pipeline</h3>
              <p class="text-[11.5px] text-slate-400 dark:text-zinc-500 mt-0.5"><?= $totalLeads ?> total peluang tercatat</p>
            </div>
            <a href="pipeline.php" class="rounded-lg border border-slate-200/80 dark:border-white/[0.08] bg-slate-50 dark:bg-white/[0.04] hover:bg-slate-100 dark:hover:bg-white/[0.08] px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:text-zinc-300 transition-colors">
              Lihat Board
            </a>
          </div>

          <div class="flex flex-col sm:flex-row items-center gap-5">
            <div class="relative h-36 w-36 shrink-0">
              <canvas id="pipelineDonutChart"></canvas>
              <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                <span class="text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white leading-none tabular-nums"><?= $winRate ?>%</span>
                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-zinc-500 mt-1">Win Rate</span>
              </div>
            </div>

            <div class="flex-1 w-full space-y-1.5">
              <?php foreach (PIPELINE_STATUSES as $st):
                $cnt = $pipeline[$st]['count'];
                $pct = (int) round(($cnt / $safeTotalLeads) * 100);
              ?>
                <a href="pipeline.php?status=<?= urlencode($st) ?>" class="flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">
                  <div class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full shrink-0" style="background-color:<?= PIPELINE_META[$st]['color'] ?>"></span>
                    <span class="font-medium text-slate-600 dark:text-zinc-300"><?= e($st) ?></span>
                  </div>
                  <span class="font-bold text-slate-900 dark:text-white tabular-nums"><?= $cnt ?> <span class="text-[11px] font-normal text-slate-400 dark:text-zinc-500">(<?= $pct ?>%)</span></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <!-- Tabbed Top Klien | Layanan Teratas -->
        <div class="saas-card rounded-2xl p-5 sm:p-6 flex flex-col justify-between gap-4">
          <div>
            <div class="flex items-center justify-between gap-2 mb-5">
              <h3 id="ranking-card-title" class="text-sm font-bold text-slate-900 dark:text-white">Top Klien Cetak</h3>
              <div class="inline-flex rounded-lg bg-slate-100 dark:bg-white/[0.06] p-0.5">
                <button type="button" id="tab-clients-btn" class="rounded-md px-2.5 py-1 text-[11px] font-semibold bg-white dark:bg-indigo-500 text-slate-900 dark:text-white shadow-xs transition-all cursor-pointer">Klien</button>
                <button type="button" id="tab-services-btn" class="rounded-md px-2.5 py-1 text-[11px] font-semibold text-slate-500 dark:text-zinc-400 hover:text-slate-800 dark:hover:text-zinc-200 transition-all cursor-pointer">Layanan</button>
              </div>
            </div>

            <div id="tab-clients-panel" class="space-y-3.5">
              <?php if (!$topClients): ?>
                <p class="py-8 text-center text-xs text-slate-400">Belum ada data klien.</p>
              <?php else: foreach ($topClients as $cl):
                $pct = max(12, (int) round(((float) $cl['total_value'] / $maxClientValue) * 100));
              ?>
                <div class="space-y-1">
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="font-semibold text-slate-700 dark:text-zinc-200 truncate" title="<?= e($cl['display_name']) ?>"><?= e($cl['display_name']) ?></span>
                    <span class="font-bold text-slate-900 dark:text-white text-[11.5px] tabular-nums shrink-0"><?= format_short_rupiah($cl['total_value']) ?></span>
                  </div>
                  <div class="h-1.5 w-full rounded-full bg-slate-100 dark:bg-white/[0.06] overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-r from-indigo-600 to-cyan-500 dark:from-indigo-500 dark:to-cyan-400" style="width:<?= $pct ?>%"></div>
                  </div>
                </div>
              <?php endforeach; endif; ?>
            </div>

            <div id="tab-services-panel" class="hidden space-y-3.5">
              <?php foreach ($topServices as $idx => $srv):
                $pct = (int) round(((int) $srv['total_leads'] / $safeTotalLeads) * 100);
                $col = $serviceColors[$idx % count($serviceColors)];
              ?>
                <div class="space-y-1">
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="font-semibold text-slate-700 dark:text-zinc-200 truncate"><?= e($srv['product_or_service']) ?></span>
                    <span class="font-bold text-slate-900 dark:text-white tabular-nums shrink-0"><?= $pct ?>%</span>
                  </div>
                  <div class="h-1.5 w-full rounded-full bg-slate-100 dark:bg-white/[0.06] overflow-hidden">
                    <div class="h-full rounded-full" style="width:<?= max(8, $pct) ?>%;background-color:<?= $col ?>"></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <a href="leads.php?new=1" class="flex items-center justify-center gap-1.5 rounded-xl border border-dashed border-slate-300 dark:border-white/[0.14] hover:border-indigo-400 dark:hover:border-indigo-400/50 bg-slate-50/50 dark:bg-white/[0.02] hover:bg-indigo-50/40 dark:hover:bg-indigo-500/[0.08] py-2 text-xs font-semibold text-slate-600 dark:text-zinc-300 hover:text-indigo-600 dark:hover:text-indigo-300 transition-all">
            <i data-lucide="plus" class="h-3.5 w-3.5"></i>
            <span>Catat Peluang Order Baru</span>
          </a>
        </div>
      </section>
    </div>

    <!-- RIGHT COLUMN (4 COLS) -->
    <div class="xl:col-span-4 space-y-6">
      <!-- 1. KALENDER FOLLOW-UP (INTERACTIVE 7-DAY STRIP) -->
      <section class="saas-card rounded-2xl overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-white/[0.06]">
          <div class="flex items-center gap-2">
            <i data-lucide="calendar-clock" class="h-4 w-4 text-indigo-600 dark:text-indigo-400"></i>
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Kalender Follow-up</h3>
          </div>
          <span class="rounded-lg bg-slate-100 dark:bg-white/[0.06] px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:text-zinc-300">
            <?= e($monthLong[(int) date('n')] . ' ' . date('Y')) ?>
          </span>
        </div>

        <div class="p-5">
          <div id="calendar-strip" class="grid grid-cols-7 gap-1 pb-4 border-b border-slate-100 dark:border-white/[0.06]">
            <?php foreach ($weekDays as $wd): ?>
              <button
                type="button"
                data-day-key="<?= e($wd['key']) ?>"
                class="cal-day-btn flex flex-col items-center justify-center rounded-xl py-2 transition-all cursor-pointer <?= $wd['isToday'] ? 'bg-indigo-600 dark:bg-indigo-500 text-white shadow-sm' : 'text-slate-600 dark:text-zinc-400 hover:bg-slate-100 dark:hover:bg-white/[0.05]' ?>"
              >
                <span class="text-[10px] font-semibold <?= $wd['isToday'] ? 'text-indigo-100' : 'text-slate-400 dark:text-zinc-500' ?>"><?= e($wd['dayName']) ?></span>
                <span class="mt-1 text-xs font-extrabold leading-none tabular-nums"><?= e($wd['dateNum']) ?></span>
                <span class="mt-1.5 h-1.5 w-1.5 rounded-full <?= $wd['hasEvents'] ? ($wd['isToday'] ? 'bg-amber-300' : 'bg-rose-500') : 'bg-transparent' ?>"></span>
              </button>
            <?php endforeach; ?>
          </div>

          <div class="mt-4 flex items-center justify-between">
            <p id="cal-list-label" class="text-[10.5px] font-bold uppercase tracking-[0.07em] text-slate-400 dark:text-zinc-500">Jadwal Terdekat</p>
            <div class="flex items-center gap-2.5">
              <button type="button" id="cal-reset-btn" class="hidden text-[11px] font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-zinc-200 cursor-pointer">Semua</button>
              <a href="followups.php" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Lihat Semua</a>
            </div>
          </div>

          <div id="followup-timeline" class="mt-3 space-y-1.5">
            <?php if (!$upcomingFollowups): ?>
              <div class="rounded-xl border border-dashed border-slate-200 dark:border-white/[0.08] py-7 text-center text-xs text-slate-400">
                Belum ada jadwal follow-up aktif.
              </div>
            <?php else: foreach ($upcomingFollowups as $item):
              $ts = strtotime((string) $item['next_followup_at']);
              $dayKey = $ts ? date('Y-m-d', $ts) : '';
              $isOverdue = $ts && $ts < $nowTs;
              $timeStr = $ts ? date('H:i', $ts) : '--:--';
              $dateShort = $ts ? date('d', $ts) . ' ' . $monthShort[(int) date('n', $ts)] : '';
              $dotColor = $channelDots[$item['channel']] ?? '#6366f1';
            ?>
              <a href="followups.php" data-fu-day="<?= e($dayKey) ?>" class="fu-row group flex items-start gap-3 rounded-xl p-2.5 -mx-1 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">
                <div class="w-12 shrink-0 text-right pt-0.5 font-mono-num">
                  <p class="text-[11px] font-bold text-slate-700 dark:text-zinc-200 leading-none"><?= e($timeStr) ?></p>
                  <p class="text-[10px] text-slate-400 dark:text-zinc-500 mt-1"><?= e($dateShort) ?></p>
                </div>
                <div class="pt-1.5 shrink-0">
                  <span class="block h-2 w-2 rounded-full ring-4 ring-slate-100 dark:ring-white/[0.05]" style="background-color:<?= $dotColor ?>"></span>
                </div>
                <div class="min-w-0 flex-1">
                  <p class="text-xs font-bold text-slate-900 dark:text-zinc-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 truncate transition-colors"><?= e($item['company_name'] ?: $item['contact_person']) ?></p>
                  <p class="text-[11px] text-slate-500 dark:text-zinc-400 truncate mt-0.5"><?= e($item['next_action'] ?: $item['activity_summary']) ?></p>
                </div>
                <span class="shrink-0 rounded-md px-2 py-0.5 text-[10px] font-semibold <?= $isOverdue ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-300 border border-rose-200/70 dark:border-rose-500/25' : 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/25' ?>">
                  <?= $isOverdue ? 'Lewat' : 'Jadwal' ?>
                </span>
              </a>
            <?php endforeach; endif; ?>
            <div id="fu-empty-day" class="hidden rounded-xl border border-dashed border-slate-200 dark:border-white/[0.08] py-7 text-center text-xs text-slate-400">
              Tidak ada jadwal follow-up pada tanggal ini.
            </div>
          </div>
        </div>
      </section>

      <!-- 2. RINGKASAN PROFIL & AKSES CEPAT -->
      <section class="saas-card rounded-2xl p-5">
        <div class="flex items-center justify-between gap-3">
          <div class="flex items-center gap-3 min-w-0">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-900 dark:bg-indigo-500 text-sm font-extrabold text-white shadow-xs">
              <?= e($initials) ?>
            </div>
            <div class="min-w-0">
              <h4 class="text-sm font-bold text-slate-900 dark:text-white truncate"><?= e($user['full_name']) ?></h4>
              <p class="text-[11.5px] text-slate-500 dark:text-zinc-400 truncate">
                <?= $user['role'] === 'Admin' ? 'Administrator CRM' : 'Sales Percetakan' ?> &bull; VellumFlow
              </p>
            </div>
          </div>
          <a href="<?= $user['role'] === 'Admin' ? 'pengguna.php' : 'laporan.php' ?>" title="Buka Pengaturan / Laporan" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200/80 dark:border-white/[0.08] text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-300 hover:bg-slate-50 dark:hover:bg-white/[0.05] transition-colors">
            <i data-lucide="arrow-up-right" class="h-4 w-4"></i>
          </a>
        </div>

        <div class="mt-4 pt-4 border-t border-slate-100 dark:border-white/[0.06] grid grid-cols-3 gap-2 text-center">
          <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] py-2.5 px-1">
            <p class="text-[10.5px] font-medium text-slate-400 dark:text-zinc-500">Contacts</p>
            <p class="mt-0.5 text-sm font-extrabold text-slate-900 dark:text-white tabular-nums"><?= (int) $cStats['total_contacts'] ?></p>
          </div>
          <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] py-2.5 px-1">
            <p class="text-[10.5px] font-medium text-slate-400 dark:text-zinc-500">Aktif</p>
            <p class="mt-0.5 text-sm font-extrabold text-indigo-600 dark:text-indigo-400 tabular-nums"><?= $activeLeads ?></p>
          </div>
          <div class="rounded-xl bg-slate-50/80 dark:bg-white/[0.03] py-2.5 px-1">
            <p class="text-[10.5px] font-medium text-slate-400 dark:text-zinc-500">Win Rate</p>
            <p class="mt-0.5 text-sm font-extrabold text-emerald-600 dark:text-emerald-400 tabular-nums"><?= $winRate ?>%</p>
          </div>
        </div>
      </section>
    </div>
  </div>
</div>

<script>
(function () {
  const trendData = <?= json_encode(array_map(static fn($b) => [
      'label' => $b['label'],
      'pipeline' => $b['pipeline_value'],
      'won' => $b['won_value'],
  ], $buckets)) ?>;

  const pipelineCounts = <?= json_encode(array_values(array_map(static fn($st) => $pipeline[$st]['count'], PIPELINE_STATUSES))) ?>;
  const pipelineLabels = <?= json_encode(PIPELINE_STATUSES) ?>;
  const pipelineColors = <?= json_encode(array_values(array_map(static fn($st) => PIPELINE_META[$st]['color'], PIPELINE_STATUSES))) ?>;

  let areaChart = null;
  let donutChart = null;

  function shortRp(v) {
    if (v >= 1e9) return 'Rp ' + (v / 1e9).toFixed(1) + ' M';
    if (v >= 1e6) return 'Rp ' + (v / 1e6).toFixed(1) + ' jt';
    if (v >= 1e3) return 'Rp ' + Math.round(v / 1e3) + ' rb';
    return 'Rp ' + v;
  }

  function renderCharts() {
    const isDark = document.documentElement.classList.contains('dark');
    const gridColor = isDark ? 'rgba(255,255,255,0.06)' : 'rgba(15,23,42,0.06)';
    const tickColor = isDark ? '#71717a' : '#64748b';
    const pipeStroke = isDark ? '#818cf8' : '#4f46e5';
    const wonStroke = isDark ? '#34d399' : '#10b981';

    if (areaChart) areaChart.destroy();
    const ctxArea = document.getElementById('trendAreaChart').getContext('2d');
    const gradPipe = ctxArea.createLinearGradient(0, 0, 0, 230);
    gradPipe.addColorStop(0, isDark ? 'rgba(129,140,248,0.24)' : 'rgba(79,70,229,0.18)');
    gradPipe.addColorStop(1, 'rgba(79,70,229,0.0)');
    const gradWon = ctxArea.createLinearGradient(0, 0, 0, 230);
    gradWon.addColorStop(0, isDark ? 'rgba(52,211,153,0.24)' : 'rgba(16,185,129,0.20)');
    gradWon.addColorStop(1, 'rgba(16,185,129,0.0)');

    areaChart = new Chart(ctxArea, {
      type: 'line',
      data: {
        labels: trendData.map((d) => d.label),
        datasets: [
          {
            label: 'Potensi Pipeline',
            data: trendData.map((d) => d.pipeline),
            borderColor: pipeStroke,
            backgroundColor: gradPipe,
            borderWidth: 2.2,
            tension: 0.4,
            fill: true,
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: pipeStroke,
          },
          {
            label: 'Omzet Won',
            data: trendData.map((d) => d.won),
            borderColor: wonStroke,
            backgroundColor: gradWon,
            borderWidth: 2.2,
            tension: 0.4,
            fill: true,
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: wonStroke,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: isDark ? '#181b26' : '#0f172a',
            titleColor: '#f8fafc',
            bodyColor: '#cbd5e1',
            borderColor: isDark ? 'rgba(255,255,255,0.1)' : 'transparent',
            borderWidth: 1,
            padding: 10,
            cornerRadius: 10,
            callbacks: {
              label: (ctx) => ' ' + ctx.dataset.label + ': ' + shortRp(ctx.parsed.y),
            },
          },
        },
        scales: {
          x: { grid: { display: false }, ticks: { color: tickColor, font: { size: 11, weight: '500' } } },
          y: {
            grid: { color: gridColor },
            border: { display: false },
            ticks: { color: tickColor, font: { size: 10.5 }, callback: (v) => shortRp(v) },
          },
        },
      },
    });

    if (donutChart) donutChart.destroy();
    const ctxDonut = document.getElementById('pipelineDonutChart').getContext('2d');
    const hasLeads = pipelineCounts.some((c) => c > 0);
    donutChart = new Chart(ctxDonut, {
      type: 'doughnut',
      data: {
        labels: hasLeads ? pipelineLabels : ['Kosong'],
        datasets: [{
          data: hasLeads ? pipelineCounts : [1],
          backgroundColor: hasLeads ? pipelineColors : [isDark ? '#27272a' : '#e2e8f0'],
          borderWidth: 0,
          borderRadius: 5,
          spacing: hasLeads ? 3 : 0,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '76%',
        plugins: { legend: { display: false } },
      },
    });
  }

  renderCharts();
  window.addEventListener('cetakpro:theme', renderCharts);

  // Tab switcher: Top Klien vs Layanan
  const btnClients = document.getElementById('tab-clients-btn');
  const btnServices = document.getElementById('tab-services-btn');
  const panelClients = document.getElementById('tab-clients-panel');
  const panelServices = document.getElementById('tab-services-panel');
  const cardTitle = document.getElementById('ranking-card-title');

  function switchRankingTab(tab) {
    const activeCls = ['bg-white', 'dark:bg-indigo-500', 'text-slate-900', 'dark:text-white', 'shadow-xs'];
    const idleCls = ['text-slate-500', 'dark:text-zinc-400', 'hover:text-slate-800', 'dark:hover:text-zinc-200'];
    if (tab === 'clients') {
      panelClients.classList.remove('hidden');
      panelServices.classList.add('hidden');
      cardTitle.textContent = 'Top Klien Cetak';
      btnClients.classList.add(...activeCls);
      btnClients.classList.remove(...idleCls);
      btnServices.classList.remove(...activeCls);
      btnServices.classList.add(...idleCls);
    } else {
      panelClients.classList.add('hidden');
      panelServices.classList.remove('hidden');
      cardTitle.textContent = 'Layanan Teratas';
      btnServices.classList.add(...activeCls);
      btnServices.classList.remove(...idleCls);
      btnClients.classList.remove(...activeCls);
      btnClients.classList.add(...idleCls);
    }
  }
  btnClients.addEventListener('click', () => switchRankingTab('clients'));
  btnServices.addEventListener('click', () => switchRankingTab('services'));

  // Interactive 7-day calendar filter
  let selectedDay = null;
  const dayBtns = document.querySelectorAll('.cal-day-btn');
  const fuRows = document.querySelectorAll('.fu-row');
  const emptyDay = document.getElementById('fu-empty-day');
  const resetBtn = document.getElementById('cal-reset-btn');
  const listLabel = document.getElementById('cal-list-label');

  function applyCalendarFilter(dayKey) {
    selectedDay = dayKey;
    let visible = 0;
    fuRows.forEach((row) => {
      const match = !dayKey || row.dataset.fuDay === dayKey;
      row.classList.toggle('hidden', !match);
      if (match) visible++;
    });
    if (emptyDay) emptyDay.classList.toggle('hidden', visible > 0 || !dayKey);
    if (resetBtn) resetBtn.classList.toggle('hidden', !dayKey);
    if (listLabel) listLabel.textContent = dayKey ? 'JADWAL ' + dayKey : 'JADWAL TERDEKAT';

    dayBtns.forEach((b) => {
      const active = dayKey ? b.dataset.dayKey === dayKey : b.dataset.dayKey === '<?= date('Y-m-d') ?>';
      b.classList.toggle('bg-indigo-600', active);
      b.classList.toggle('dark:bg-indigo-500', active);
      b.classList.toggle('text-white', active);
      b.classList.toggle('shadow-sm', active);
      b.classList.toggle('text-slate-600', !active);
      b.classList.toggle('dark:text-zinc-400', !active);
    });
  }

  dayBtns.forEach((b) => {
    b.addEventListener('click', () => {
      const k = b.dataset.dayKey;
      applyCalendarFilter(selectedDay === k ? null : k);
    });
  });
  if (resetBtn) resetBtn.addEventListener('click', () => applyCalendarFilter(null));

  // Real-time WIB Clock
  const clockEl = document.getElementById('live-clock');
  if (clockEl) {
    const days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    const months = ['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'];
    function tickClock() {
      const now = new Date();
      const wib = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Jakarta' }));
      const pad = (n) => String(n).padStart(2, '0');
      clockEl.textContent =
        days[wib.getDay()] + ', ' + pad(wib.getDate()) + ' ' + months[wib.getMonth()] + ' ' +
        wib.getFullYear() + ' • ' + pad(wib.getHours()) + ':' + pad(wib.getMinutes()) + ':' + pad(wib.getSeconds()) + ' WIB';
    }
    tickClock();
    setInterval(tickClock, 1000);
  }
})();
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$pdo = get_db();
$salesOptions = get_active_sales_users($pdo);

$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$salesFilter = (string) ($_GET['sales_id'] ?? 'all');

$conds = [];
$params = [];
if ($user['role'] === 'Sales') {
    $conds[] = 'l.assigned_sales_id = :uid';
    $params[':uid'] = (int) $user['user_id'];
} elseif ($salesFilter !== 'all' && (int) $salesFilter > 0) {
    $conds[] = 'l.assigned_sales_id = :sid';
    $params[':sid'] = (int) $salesFilter;
}
if ($from !== '') {
    $conds[] = 'DATE(l.created_at) >= :from_dt';
    $params[':from_dt'] = $from;
}
if ($to !== '') {
    $conds[] = 'DATE(l.created_at) <= :to_dt';
    $params[':to_dt'] = $to;
}
$whereSql = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

// Pipeline summary
$pStmt = $pdo->prepare("SELECT l.pipeline_status AS status, COUNT(*) AS cnt, COALESCE(SUM(l.estimated_value),0) AS total_value FROM leads l {$whereSql} GROUP BY l.pipeline_status");
$pStmt->execute($params);
$pMap = [];
foreach ($pStmt->fetchAll() as $r) {
    $pMap[$r['status']] = ['count' => (int) $r['cnt'], 'total_value' => (float) $r['total_value']];
}
$pipeline = [];
foreach (PIPELINE_STATUSES as $st) {
    $pipeline[$st] = $pMap[$st] ?? ['count' => 0, 'total_value' => 0.0];
}

$wonLeads = $pipeline['Won']['count'];
$lostLeads = $pipeline['Lost']['count'];
$activeLeads = $pipeline['New']['count'] + $pipeline['Contacted']['count'] + $pipeline['Qualified']['count'];
$wonRevenue = $pipeline['Won']['total_value'];
$pipelineVal = $pipeline['New']['total_value'] + $pipeline['Contacted']['total_value'] + $pipeline['Qualified']['total_value'];
$avgDeal = $wonLeads > 0 ? round($wonRevenue / $wonLeads) : 0;
$winRate = ($wonLeads + $lostLeads) > 0 ? (int) round(($wonLeads / ($wonLeads + $lostLeads)) * 100) : 0;

// By Service
$srvStmt = $pdo->prepare(
    "SELECT l.product_or_service, COUNT(*) AS total_leads,
            SUM(CASE WHEN l.pipeline_status = 'Won' THEN 1 ELSE 0 END) AS won_leads,
            COALESCE(SUM(l.estimated_value),0) AS total_value,
            COALESCE(SUM(CASE WHEN l.pipeline_status = 'Won' THEN l.estimated_value ELSE 0 END),0) AS won_value
     FROM leads l {$whereSql}
     GROUP BY l.product_or_service
     ORDER BY won_value DESC, total_value DESC"
);
$srvStmt->execute($params);
$byService = $srvStmt->fetchAll();

// Sales performance
$userWhere = '';
$userParams = [];
if ($user['role'] === 'Sales') {
    $userWhere = 'WHERE u.user_id = :uid';
    $userParams[':uid'] = (int) $user['user_id'];
} elseif ($salesFilter !== 'all' && (int) $salesFilter > 0) {
    $userWhere = 'WHERE u.user_id = :sid';
    $userParams[':sid'] = (int) $salesFilter;
}
$spStmt = $pdo->prepare(
    "SELECT u.user_id, u.full_name,
            (SELECT COUNT(*) FROM contacts c WHERE c.assigned_sales_id = u.user_id) AS contacts_count,
            (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id) AS total_leads,
            (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id AND l.pipeline_status = 'Won') AS won_leads,
            (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id AND l.pipeline_status = 'Lost') AS lost_leads,
            (SELECT COALESCE(SUM(l.estimated_value),0) FROM leads l WHERE l.assigned_sales_id = u.user_id AND l.pipeline_status = 'Won') AS won_value,
            (SELECT COUNT(*) FROM followups f WHERE f.created_by = u.user_id) AS followups_count
     FROM users u {$userWhere}
     ORDER BY won_value DESC, total_leads DESC"
);
$spStmt->execute($userParams);
$salesPerf = $spStmt->fetchAll();

// Lost history
$lostWhere = $conds ? 'WHERE ' . implode(' AND ', $conds) . " AND l.pipeline_status = 'Lost'" : "WHERE l.pipeline_status = 'Lost'";
$lostStmt = $pdo->prepare(
    "SELECT l.*, c.contact_person, c.company_name, u.full_name AS assigned_sales_name
     FROM leads l
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = l.assigned_sales_id
     {$lostWhere}
     ORDER BY l.closed_at DESC, l.updated_at DESC"
);
$lostStmt->execute($params);
$lostHistory = $lostStmt->fetchAll();

$exportQs = http_build_query(['from' => $from, 'to' => $to, 'sales_id' => $salesFilter]);

$pageTitle = 'Laporan';
$activeMenu = 'laporan';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="text-xl font-extrabold text-slate-900">Laporan Penjualan & Evaluasi Pipeline</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Analitik omzet percetakan, layanan terlaris, kinerja tim sales, dan riwayat lead lost.</p>
    </div>
    <a href="export_csv.php?<?= e($exportQs) ?>" class="inline-flex items-center justify-center gap-2 rounded-2xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm">
      <i data-lucide="download" class="h-4 w-4"></i>
      Export CSV
    </a>
  </div>

  <!-- Filter Bar -->
  <form method="GET" action="laporan.php" class="rounded-2xl bg-white p-4 border border-slate-200/80 shadow-sm flex flex-wrap items-end gap-3">
    <div>
      <label class="block text-[11px] font-semibold text-slate-500 mb-1">Dari Tanggal</label>
      <input type="date" name="from" value="<?= e($from) ?>" class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm">
    </div>
    <div>
      <label class="block text-[11px] font-semibold text-slate-500 mb-1">Sampai Tanggal</label>
      <input type="date" name="to" value="<?= e($to) ?>" class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm">
    </div>
    <?php if ($user['role'] === 'Admin'): ?>
      <div>
        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Sales</label>
        <select name="sales_id" class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm bg-white">
          <option value="all">Semua Sales</option>
          <?php foreach ($salesOptions as $so): ?>
            <option value="<?= (int) $so['user_id'] ?>" <?= (string) $so['user_id'] === $salesFilter ? 'selected' : '' ?>><?= e($so['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2 text-xs font-semibold text-white shadow-xs transition-colors cursor-pointer">Terapkan</button>
    <a href="laporan.php" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600">Reset</a>
  </form>

  <!-- Summary KPIs -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="rounded-3xl bg-white p-5 border border-slate-200/80 shadow-sm">
      <p class="text-xs font-semibold uppercase text-slate-500">Total Omzet (Won)</p>
      <p class="mt-2 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400"><?= format_rupiah($wonRevenue) ?></p>
      <p class="mt-1 text-xs text-slate-500">Dari <?= $wonLeads ?> deal berhasil</p>
    </div>
    <div class="rounded-3xl bg-white p-5 border border-slate-200/80 shadow-sm">
      <p class="text-xs font-semibold uppercase text-slate-500">Nilai Pipeline Aktif</p>
      <p class="mt-2 text-2xl font-extrabold text-indigo-600 dark:text-indigo-400 tabular-nums"><?= format_rupiah($pipelineVal) ?></p>
      <p class="mt-1 text-xs text-slate-500"><?= $activeLeads ?> lead sedang berjalan</p>
    </div>
    <div class="rounded-3xl bg-white p-5 border border-slate-200/80 shadow-sm">
      <p class="text-xs font-semibold uppercase text-slate-500">Win Rate (Konversi)</p>
      <p class="mt-2 text-2xl font-extrabold text-slate-900"><?= $winRate ?>%</p>
      <p class="mt-1 text-xs text-slate-500">Won: <?= $wonLeads ?> • Lost: <?= $lostLeads ?></p>
    </div>
    <div class="rounded-3xl bg-white p-5 border border-slate-200/80 shadow-sm">
      <p class="text-xs font-semibold uppercase text-slate-500">Rata-rata Nilai Deal</p>
      <p class="mt-2 text-2xl font-extrabold text-slate-900"><?= format_short_rupiah($avgDeal) ?></p>
      <p class="mt-1 text-xs text-slate-500">Per transaksi Won</p>
    </div>
  </div>

  <!-- Chart + Services -->
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-6 rounded-3xl bg-white p-5 border border-slate-200/80 shadow-sm">
      <h3 class="text-base font-bold text-slate-900">Distribusi Nilai Pipeline per Tahap</h3>
      <p class="text-xs text-slate-500 mb-4">Total estimasi nilai (Rupiah) pada setiap status</p>
      <div class="h-64 relative"><canvas id="reportBarChart"></canvas></div>
    </div>

    <div class="lg:col-span-6 rounded-3xl bg-white p-5 border border-slate-200/80 shadow-sm">
      <h3 class="text-base font-bold text-slate-900">Ringkasan Produk & Layanan Percetakan</h3>
      <p class="text-xs text-slate-500 mb-4">Kontribusi nilai order berdasarkan kategori layanan cetak</p>
      <div class="space-y-2.5 max-h-64 overflow-y-auto pr-1">
        <?php foreach ($byService as $srv): ?>
          <div class="rounded-2xl bg-slate-50 p-3 flex items-center justify-between gap-3">
            <div class="min-w-0">
              <p class="text-sm font-bold text-slate-800 truncate"><?= e($srv['product_or_service']) ?></p>
              <p class="text-xs text-slate-500"><?= (int) $srv['total_leads'] ?> lead (<?= (int) $srv['won_leads'] ?> Won)</p>
            </div>
            <div class="text-right shrink-0">
              <p class="text-sm font-extrabold text-emerald-700 dark:text-emerald-400"><?= format_short_rupiah($srv['won_value']) ?></p>
              <p class="text-[11px] text-slate-400">Total: <?= format_short_rupiah($srv['total_value']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Sales Performance Table -->
  <div class="rounded-3xl bg-white border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
      <h3 class="text-base font-bold text-slate-900">Performa Tim Sales</h3>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
          <tr>
            <th class="px-5 py-3">Nama Sales</th>
            <th class="px-4 py-3 text-center">Contacts</th>
            <th class="px-4 py-3 text-center">Total Leads</th>
            <th class="px-4 py-3 text-center">Won</th>
            <th class="px-4 py-3 text-center">Lost</th>
            <th class="px-4 py-3 text-center">Follow-ups</th>
            <th class="px-5 py-3 text-right">Omzet Won</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($salesPerf as $sp): ?>
            <tr>
              <td class="px-5 py-3 font-bold text-slate-900"><?= e($sp['full_name']) ?></td>
              <td class="px-4 py-3 text-center"><?= (int) $sp['contacts_count'] ?></td>
              <td class="px-4 py-3 text-center font-semibold"><?= (int) $sp['total_leads'] ?></td>
              <td class="px-4 py-3 text-center font-bold text-emerald-600"><?= (int) $sp['won_leads'] ?></td>
              <td class="px-4 py-3 text-center font-semibold text-rose-600"><?= (int) $sp['lost_leads'] ?></td>
              <td class="px-4 py-3 text-center"><?= (int) $sp['followups_count'] ?></td>
              <td class="px-5 py-3 text-right font-extrabold text-emerald-700 dark:text-emerald-400"><?= format_rupiah($sp['won_value']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Lost Leads History -->
  <div class="rounded-3xl bg-white border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
      <h3 class="text-base font-bold text-slate-900">Riwayat Lead Lost & Alasan Kalah</h3>
      <p class="text-xs text-slate-500">Lead berstatus Lost tetap disimpan sebagai riwayat evaluasi bisnis</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
          <tr>
            <th class="px-5 py-3">Lead & Contact</th>
            <th class="px-4 py-3">Nilai Potensi</th>
            <th class="px-4 py-3">Alasan Kalah (lost_reason)</th>
            <th class="px-4 py-3">Sales</th>
            <th class="px-4 py-3">Ditutup</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$lostHistory): ?>
            <tr><td colspan="5" class="px-5 py-8 text-center text-xs text-slate-500">Tidak ada riwayat lead Lost pada periode ini.</td></tr>
          <?php else: foreach ($lostHistory as $lh): ?>
            <tr>
              <td class="px-5 py-3">
                <div class="font-bold text-slate-900"><?= e($lh['lead_title']) ?></div>
                <div class="text-xs text-slate-500"><?= e($lh['lead_code']) ?> • <?= e($lh['company_name'] ?: $lh['contact_person']) ?></div>
              </td>
              <td class="px-4 py-3 font-semibold whitespace-nowrap"><?= format_rupiah($lh['estimated_value']) ?></td>
              <td class="px-4 py-3 text-xs text-rose-600 dark:text-rose-300 max-w-md"><?= e($lh['lost_reason'] ?: '-') ?></td>
              <td class="px-4 py-3 text-xs"><?= e($lh['assigned_sales_name']) ?></td>
              <td class="px-4 py-3 text-xs whitespace-nowrap"><?= format_date_id($lh['closed_at']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function () {
  let barChart = null;
  const labels = <?= json_encode(PIPELINE_STATUSES) ?>;
  const values = <?= json_encode(array_values(array_map(static fn($st) => $pipeline[$st]['total_value'], PIPELINE_STATUSES))) ?>;
  const colors = <?= json_encode(array_values(array_map(static fn($st) => PIPELINE_META[$st]['color'], PIPELINE_STATUSES))) ?>;

  function renderReportChart() {
    const isDark = document.documentElement.classList.contains('dark');
    const gridColor = isDark ? 'rgba(255,255,255,0.06)' : 'rgba(15,23,42,0.06)';
    const tickColor = isDark ? '#71717a' : '#64748b';
    if (barChart) barChart.destroy();
    const ctx = document.getElementById('reportBarChart').getContext('2d');
    barChart = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: 'Total Nilai (Rp)',
          data: values,
          backgroundColor: colors,
          borderRadius: 8,
          maxBarThickness: 46,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: isDark ? '#181b26' : '#0f172a',
            padding: 10,
            cornerRadius: 10,
          }
        },
        scales: {
          x: { grid: { display: false }, ticks: { color: tickColor, font: { size: 11, weight: '500' } } },
          y: {
            grid: { color: gridColor },
            border: { display: false },
            ticks: {
              color: tickColor,
              font: { size: 10.5 },
              callback: (v) => v >= 1e6 ? 'Rp ' + (v / 1e6).toFixed(0) + ' jt' : 'Rp ' + v
            }
          }
        }
      }
    });
  }

  renderReportChart();
  window.addEventListener('cetakpro:theme', renderReportChart);
})();
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>

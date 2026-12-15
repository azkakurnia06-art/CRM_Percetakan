<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$pdo = get_db();

$leadId = (int) ($_GET['lead_id'] ?? 0);
if ($leadId <= 0) {
    set_flash('error', 'Quotation tidak ditemukan', 'Pilih lead yang valid untuk mencetak surat penawaran.');
    redirect('leads.php');
}

$stmt = $pdo->prepare(
    'SELECT l.*,
            c.contact_code, c.company_name, c.contact_person, c.job_title,
            c.email AS contact_email, c.phone AS contact_phone, c.whatsapp AS contact_whatsapp,
            c.address, c.city, c.province, c.postal_code, c.lifecycle_status,
            u.full_name AS sales_name, u.email AS sales_email, u.phone AS sales_phone
     FROM leads l
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = l.assigned_sales_id
     WHERE l.lead_id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $leadId]);
$lead = $stmt->fetch();

if (!$lead) {
    set_flash('error', 'Lead tidak ditemukan');
    redirect('leads.php');
}

if ($user['role'] === 'Sales' && (int) $lead['assigned_sales_id'] !== (int) $user['user_id']) {
    http_response_code(403);
    set_flash('error', 'Akses ditolak', 'Anda hanya dapat mencetak quotation untuk lead milik Anda.');
    redirect('leads.php');
}

$quoteNumber = 'QT-' . str_replace('LD-', '', (string) $lead['lead_code']);
$issueDate = format_date_id(date('Y-m-d'));
$validUntil = $lead['expected_close_date']
    ? format_date_id((string) $lead['expected_close_date'])
    : format_date_id(date('Y-m-d', strtotime('+14 day')));

$subtotal = (float) $lead['estimated_value'];
$includePpn = isset($_GET['ppn']) && $_GET['ppn'] === '1';
$ppnAmount = $includePpn ? round($subtotal * 0.11) : 0.0;
$grandTotal = $subtotal + $ppnAmount;

$clientName = $lead['company_name'] ?: $lead['contact_person'];
$clientAddressParts = array_filter([$lead['address'], $lead['city'], $lead['province'], $lead['postal_code']]);
$clientAddress = $clientAddressParts ? implode(', ', $clientAddressParts) : 'Indonesia';

$waMessage = sprintf(
    "Halo %s, saya %s dari VellumFlow Print Studio. Berikut kami kirimkan penawaran harga (%s) untuk pesanan: %s dengan estimasi total %s. Mohon konfirmasinya apabila ada revisi spesifikasi cetak. Terima kasih!",
    $lead['contact_person'],
    $lead['sales_name'],
    $quoteNumber,
    $lead['lead_title'],
    format_rupiah($grandTotal)
);
$waLink = whatsapp_url($lead['contact_whatsapp'] ?: $lead['contact_phone'], $waMessage);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Quotation <?= e($quoteNumber) ?> — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="assets/images/logo-mark.svg?v=2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest"></script>
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    .font-mono-num { font-family: 'JetBrains Mono', ui-monospace, monospace; font-variant-numeric: tabular-nums; }
    .cmyk-bar {
      background: linear-gradient(90deg, #06b6d4 0%, #06b6d4 25%, #ec4899 25%, #ec4899 50%, #f59e0b 50%, #f59e0b 75%, #4f46e5 75%, #4f46e5 100%);
    }
    @media print {
      @page { size: A4; margin: 12mm; }
      body { background: #ffffff !important; padding: 0 !important; }
      .no-print { display: none !important; }
      .quote-sheet {
        box-shadow: none !important;
        border: none !important;
        border-radius: 0 !important;
        max-width: 100% !important;
        margin: 0 !important;
      }
      * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    }
  </style>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 py-6 px-4 sm:px-6 antialiased">

  <!-- Top Action Toolbar (Hidden when printing) -->
  <div class="no-print max-w-[820px] mx-auto mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white border border-slate-200/90 px-4 py-3 shadow-sm">
    <div class="flex items-center gap-2.5">
      <a href="leads.php" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
        <i data-lucide="arrow-left" class="h-3.5 w-3.5"></i>
        <span>Kembali</span>
      </a>
      <a
        href="quotation.php?lead_id=<?= (int) $lead['lead_id'] ?>&ppn=<?= $includePpn ? '0' : '1' ?>"
        class="inline-flex items-center gap-1.5 rounded-xl border <?= $includePpn ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' ?> px-3 py-1.5 text-xs font-semibold transition-colors"
      >
        <i data-lucide="percent" class="h-3.5 w-3.5"></i>
        <span><?= $includePpn ? 'PPN 11% Aktif' : '+ Tambah PPN 11%' ?></span>
      </a>
    </div>

    <div class="flex items-center gap-2">
      <?php if ($waLink): ?>
        <a
          href="<?= e($waLink) ?>"
          target="_blank"
          rel="noopener"
          class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition-colors"
        >
          <i data-lucide="message-circle" class="h-3.5 w-3.5"></i>
          <span>Kirim via WhatsApp</span>
        </a>
      <?php endif; ?>
      <button
        type="button"
        onclick="window.print()"
        class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-indigo-600/20 transition-colors cursor-pointer"
      >
        <i data-lucide="printer" class="h-3.5 w-3.5"></i>
        <span>Cetak / Simpan PDF</span>
      </button>
    </div>
  </div>

  <!-- Printable A4 Quotation Sheet -->
  <article class="quote-sheet max-w-[820px] mx-auto bg-white rounded-3xl border border-slate-200/90 shadow-xl shadow-slate-900/5 overflow-hidden">
    <div class="h-1.5 w-full cmyk-bar"></div>

    <div class="p-8 sm:p-11 space-y-8">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-6 border-b border-slate-100 pb-7">
        <div class="flex items-start gap-3.5">
          <img src="assets/images/logo-mark.svg?v=2" alt="VellumFlow Logo" class="h-12 w-12 rounded-[13px] shadow-md">
          <div>
            <div class="text-xl font-extrabold tracking-[-0.03em] text-slate-900 leading-none">
              Vellum<span class="text-indigo-600">Flow</span>
            </div>
            <p class="mt-1 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-400">Print Studio • Offset &amp; Packaging</p>
            <p class="mt-2.5 text-xs text-slate-500 leading-relaxed">
              Jl. Raya Kemang Studio No. 88, Jakarta Selatan 12730<br>
              hello@vellumflow.id &bull; (021) 5580-9910
            </p>
          </div>
        </div>

        <div class="sm:text-right">
          <span class="inline-block rounded-lg bg-indigo-50 border border-indigo-100 px-2.5 py-1 text-[10.5px] font-bold uppercase tracking-widest text-indigo-700">
            Surat Penawaran Harga
          </span>
          <h1 class="mt-2 font-mono-num text-xl font-bold text-slate-900"><?= e($quoteNumber) ?></h1>
          <div class="mt-2 text-xs text-slate-500 space-y-0.5">
            <p>Tanggal Terbit: <strong class="text-slate-800"><?= e($issueDate) ?></strong></p>
            <p>Berlaku Hingga: <strong class="text-slate-800"><?= e($validUntil) ?></strong></p>
          </div>
        </div>
      </div>

      <!-- Client & Sales Meta -->
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-slate-50/90 border border-slate-100 p-4">
          <p class="text-[10.5px] font-bold uppercase tracking-[0.08em] text-slate-400">Ditujukan Kepada</p>
          <p class="mt-1.5 text-sm font-extrabold text-slate-900"><?= e($clientName) ?></p>
          <p class="text-xs font-semibold text-slate-600 mt-0.5">
            u.p. <?= e($lead['contact_person']) ?><?= $lead['job_title'] ? ' (' . e($lead['job_title']) . ')' : '' ?>
          </p>
          <p class="mt-2 text-xs text-slate-500 leading-relaxed"><?= e($clientAddress) ?></p>
          <p class="mt-1 text-xs text-slate-500"><?= e($lead['contact_phone']) ?><?= $lead['contact_email'] ? ' • ' . e($lead['contact_email']) : '' ?></p>
        </div>

        <div class="rounded-2xl bg-slate-50/90 border border-slate-100 p-4 flex flex-col justify-between">
          <div>
            <p class="text-[10.5px] font-bold uppercase tracking-[0.08em] text-slate-400">Referensi Order &amp; PIC Sales</p>
            <div class="mt-2 space-y-1.5 text-xs">
              <div class="flex justify-between gap-2">
                <span class="text-slate-500">Kode Lead</span>
                <span class="font-mono-num font-bold text-slate-800"><?= e($lead['lead_code']) ?></span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-slate-500">Status Pipeline</span>
                <span class="font-bold text-indigo-600"><?= e($lead['pipeline_status']) ?></span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-slate-500">Account Executive</span>
                <span class="font-bold text-slate-800"><?= e($lead['sales_name']) ?></span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-slate-500">Kontak Sales</span>
                <span class="text-slate-700"><?= e($lead['sales_phone'] ?: $lead['sales_email']) ?></span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Line Item Table -->
      <div class="rounded-2xl border border-slate-200/90 overflow-hidden">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-900 text-white text-[11px] uppercase tracking-wider">
            <tr>
              <th class="px-5 py-3.5 font-semibold">Deskripsi Pekerjaan &amp; Spesifikasi Cetak</th>
              <th class="px-4 py-3.5 font-semibold w-44">Kategori Layanan</th>
              <th class="px-5 py-3.5 font-semibold text-right w-40">Estimasi Biaya</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr>
              <td class="px-5 py-5 align-top">
                <p class="font-extrabold text-slate-900 text-sm"><?= e($lead['lead_title']) ?></p>
                <div class="mt-2 rounded-xl bg-slate-50 border border-slate-100 p-3 text-xs text-slate-600 leading-relaxed whitespace-pre-line">
                  <?= e($lead['requirement'] ?: 'Spesifikasi standar produksi VellumFlow Print Studio (CMYK full color, quality control pracetak).') ?>
                </div>
              </td>
              <td class="px-4 py-5 align-top text-xs font-medium text-slate-600">
                <?= e($lead['product_or_service']) ?>
              </td>
              <td class="px-5 py-5 align-top text-right font-mono-num font-bold text-slate-900 whitespace-nowrap">
                <?= format_rupiah($subtotal) ?>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Summary Totals + Terms -->
      <div class="grid grid-cols-1 sm:grid-cols-12 gap-6 items-start">
        <div class="sm:col-span-7 space-y-2 text-xs text-slate-500">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">Syarat &amp; Ketentuan Produksi</p>
          <ul class="list-disc pl-4 space-y-1 leading-relaxed">
            <li>Pembayaran DP <strong>50%</strong> saat persetujuan proof cetak &amp; penerbitan PO; pelunasan <strong>50%</strong> sebelum pengiriman.</li>
            <li>Estimasi waktu produksi dihitung sejak file siap cetak (CMYK 300 DPI / vektor) dan dummy disetujui klien.</li>
            <li>Harga penawaran berlaku 14 hari kalender sejak tanggal terbit di atas.</li>
          </ul>
        </div>

        <div class="sm:col-span-5 rounded-2xl bg-slate-50 border border-slate-200/70 p-4 space-y-2 text-xs">
          <div class="flex items-center justify-between text-slate-600">
            <span>Subtotal</span>
            <span class="font-mono-num font-semibold text-slate-800"><?= format_rupiah($subtotal) ?></span>
          </div>
          <div class="flex items-center justify-between text-slate-600">
            <span>PPN <?= $includePpn ? '(11%)' : '(Non-PKP / 0%)' ?></span>
            <span class="font-mono-num font-semibold text-slate-800"><?= format_rupiah($ppnAmount) ?></span>
          </div>
          <div class="pt-2.5 border-t border-slate-200 flex items-center justify-between">
            <span class="font-bold text-slate-900 text-sm">Total Penawaran</span>
            <span class="font-mono-num text-base font-extrabold text-indigo-600"><?= format_rupiah($grandTotal) ?></span>
          </div>
        </div>
      </div>

      <!-- Signature Block -->
      <div class="pt-6 border-t border-slate-100 grid grid-cols-2 gap-8 text-xs">
        <div>
          <p class="text-slate-500">Disetujui oleh Klien,</p>
          <div class="h-16"></div>
          <p class="font-bold text-slate-900 border-t border-slate-300 pt-1.5 inline-block min-w-[180px]"><?= e($lead['contact_person']) ?></p>
          <p class="text-[11px] text-slate-400"><?= e($clientName) ?></p>
        </div>
        <div class="text-right">
          <p class="text-slate-500">Hormat kami, VellumFlow Print Studio</p>
          <div class="h-16"></div>
          <p class="font-bold text-slate-900 border-t border-slate-300 pt-1.5 inline-block min-w-[180px]"><?= e($lead['sales_name']) ?></p>
          <p class="text-[11px] text-slate-400">Account Executive</p>
        </div>
      </div>
    </div>
  </article>

  <script>if (window.lucide) lucide.createIcons();</script>
</body>
</html>

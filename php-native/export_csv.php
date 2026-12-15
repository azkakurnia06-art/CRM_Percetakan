<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$pdo = get_db();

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

$stmt = $pdo->prepare(
    "SELECT l.lead_code, l.lead_title, l.product_or_service, c.company_name, c.contact_person,
            l.estimated_value, l.priority, l.pipeline_status, u.full_name AS sales_name,
            l.expected_close_date, l.lost_reason, l.closed_at, l.created_at
     FROM leads l
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = l.assigned_sales_id
     {$whereSql}
     ORDER BY l.created_at DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filename = 'laporan-vellumflow-' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
// UTF-8 BOM agar dibuka rapi di Microsoft Excel
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, [
    'Kode Lead', 'Judul Order Cetak', 'Layanan Percetakan', 'Perusahaan', 'PIC',
    'Estimasi Nilai (Rp)', 'Prioritas', 'Status Pipeline', 'Sales',
    'Target Close', 'Alasan Lost', 'Tanggal Ditutup', 'Tanggal Dibuat'
]);

foreach ($rows as $r) {
    fputcsv($out, [
        $r['lead_code'], $r['lead_title'], $r['product_or_service'],
        $r['company_name'] ?: '-', $r['contact_person'],
        $r['estimated_value'], $r['priority'], $r['pipeline_status'],
        $r['sales_name'], $r['expected_close_date'] ?: '-',
        $r['lost_reason'] ?: '-', $r['closed_at'] ?: '-', $r['created_at'],
    ]);
}
fclose($out);
exit;

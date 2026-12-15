<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Mengembalikan koneksi PDO MySQL tunggal (singleton).
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        $err = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Koneksi Database MySQL Gagal — CetakPro CRM</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; background: #f1f5fc; color: #0f172a; padding: 32px; }
    .card { max-width: 640px; margin: 40px auto; background: #fff; border-radius: 20px; padding: 28px; box-shadow: 0 12px 30px rgba(15,23,42,.08); border: 1px solid #e2e8f0; }
    h1 { font-size: 20px; margin: 0 0 8px; color: #be123c; }
    code { background: #f1f5f9; padding: 2px 6px; border-radius: 6px; font-size: 13px; }
    pre { background: #0f172a; color: #f8fafc; padding: 12px 14px; border-radius: 12px; overflow-x: auto; font-size: 12px; }
    ol { line-height: 1.7; font-size: 14px; }
  </style>
</head>
<body>
  <div class="card">
    <h1>Gagal Terhubung ke Database MySQL</h1>
    <p style="font-size:14px;color:#475569;">Aplikasi CetakPro CRM (PHP Native) belum dapat terhubung ke database <code>cetakpro_crm</code>.</p>
    <pre>{$err}</pre>
    <ol>
      <li>Pastikan server <strong>MySQL / MariaDB</strong> (XAMPP, MAMP, Herd, atau Laragon) sudah berjalan.</li>
      <li>Import file <code>database/schema_mysql.sql</code> melalui phpMyAdmin / TablePlus, atau jalankan <code>php database/seed.php</code>.</li>
      <li>Sesuaikan kredensial di <code>config/config.php</code> bila username/password/port MySQL Anda berbeda (default MAMP biasanya password <code>root</code> dan port <code>8889</code>).</li>
    </ol>
  </div>
</body>
</html>
HTML;
        exit;
    }
}

function generate_contact_code(PDO $pdo): string
{
    $stmt = $pdo->query('SELECT contact_code FROM contacts ORDER BY contact_id DESC LIMIT 1');
    $row = $stmt->fetch();
    if (!$row) {
        return 'CNT-001';
    }
    if (preg_match('/(\d+)$/', (string) $row['contact_code'], $m)) {
        $next = (int) $m[1] + 1;
        return sprintf('CNT-%03d', $next);
    }
    return 'CNT-001';
}

function generate_lead_code(PDO $pdo): string
{
    $year = date('Y');
    $stmt = $pdo->query('SELECT lead_code FROM leads ORDER BY lead_id DESC LIMIT 1');
    $row = $stmt->fetch();
    if (!$row) {
        return "LD-{$year}-001";
    }
    if (preg_match('/(\d+)$/', (string) $row['lead_code'], $m)) {
        $next = (int) $m[1] + 1;
        return sprintf('LD-%s-%03d', $year, $next);
    }
    return "LD-{$year}-001";
}

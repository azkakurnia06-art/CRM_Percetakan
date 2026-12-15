<?php
declare(strict_types=1);

/**
 * Skrip Seeder & Reset Database MySQL CetakPro CRM
 * Jalankan via terminal: php database/seed.php
 */

require_once __DIR__ . '/../config/config.php';

$isCli = PHP_SAPI === 'cli';

try {
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $sqlFile = __DIR__ . '/schema_mysql.sql';
    if (!is_file($sqlFile)) {
        throw new RuntimeException('File schema_mysql.sql tidak ditemukan.');
    }

    $sql = file_get_contents($sqlFile);
    if ($sql === false) {
        throw new RuntimeException('Gagal membaca schema_mysql.sql.');
    }

    $pdo->exec($sql);

    // Pastikan password_hash menggunakan hash lokal PHP saat ini untuk semua akun demo
    $freshHash = password_hash('password123', PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('UPDATE `cetakpro_crm`.`users` SET `password_hash` = :hash');
    $stmt->execute([':hash' => $freshHash]);

    $msg = "Database `cetakpro_crm` berhasil diinisialisasi dan diisi data awal percetakan!\nAkun demo (password: password123): admin, rina.sales, dimas.sales, sari.sales (nonaktif).";

    if ($isCli) {
        echo $msg . PHP_EOL;
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Seed Database</title></head><body style="font-family:system-ui;padding:32px;background:#f1f5fc;color:#0f172a;">';
        echo '<div style="max-width:560px;margin:auto;background:#fff;padding:24px;border-radius:16px;box-shadow:0 8px 24px rgba(15,23,42,.08);">';
        echo '<h2 style="margin-top:0;color:#10b981;">Berhasil!</h2>';
        echo '<p>' . nl2br(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')) . '</p>';
        echo '<p style="margin-top:20px;"><a href="../login.php" style="display:inline-block;background:#3d68e8;color:#fff;padding:10px 18px;border-radius:10px;text-decoration:none;font-weight:700;">Buka Halaman Login &rarr;</a></p>';
        echo '</div></body></html>';
    }
} catch (Throwable $e) {
    $err = 'Gagal menginisialisasi database MySQL: ' . $e->getMessage();
    if ($isCli) {
        fwrite(STDERR, $err . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<h2>Error Seed Database</h2><pre>' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8') . '</pre>';
}

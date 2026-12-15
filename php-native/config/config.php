<?php
declare(strict_types=1);

/**
 * Konfigurasi Aplikasi & Koneksi MySQL (PDO) — CetakPro CRM (PHP Native)
 * Sesuaikan DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS dengan environment
 * XAMPP / Laravel Herd / MAMP / Laragon Anda.
 */

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'VellumFlow');
define('APP_SUBTITLE', 'Print Studio CRM');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'cetakpro_crm');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function set_flash(string $type, string $title, string $description = ''): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'title' => $title,
        'description' => $description,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $token)) {
        set_flash('error', 'Sesi formulir tidak valid', 'Silakan coba kirim ulang formulir.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'dashboard.php');
    }
}

/**
 * Mengembalikan data user login aktif dari DB (validasi status aktif setiap request).
 */
function current_user(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }

    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT user_id, full_name, username, email, role, phone, account_status
         FROM users WHERE user_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['account_status'] !== 'aktif') {
        unset($_SESSION['user_id']);
        $cached = null;
        return null;
    }

    $cached = $user;
    return $cached;
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

function require_auth_json(): array
{
    $user = current_user();
    if (!$user) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    return $user;
}

function require_admin(): array
{
    $user = require_auth();
    if ($user['role'] !== 'Admin') {
        http_response_code(403);
        set_flash('error', 'Akses Ditolak', 'Halaman Manajemen Pengguna hanya untuk role Admin.');
        redirect('dashboard.php');
    }
    return $user;
}

function get_active_sales_users(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT user_id, full_name, username, role
         FROM users
         WHERE account_status = 'aktif'
         ORDER BY role ASC, full_name ASC"
    );
    return $stmt->fetchAll();
}

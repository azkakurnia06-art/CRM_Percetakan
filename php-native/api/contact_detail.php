<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
$user = require_auth_json();
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID contact tidak valid']);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare(
    'SELECT c.*, u.full_name AS assigned_sales_name
     FROM contacts c
     JOIN users u ON u.user_id = c.assigned_sales_id
     WHERE c.contact_id = :id LIMIT 1'
);
$stmt->execute([':id' => $id]);
$contact = $stmt->fetch();

if (!$contact) {
    http_response_code(404);
    echo json_encode(['error' => 'Contact tidak ditemukan']);
    exit;
}

if ($user['role'] === 'Sales' && (int) $contact['assigned_sales_id'] !== (int) $user['user_id']) {
    http_response_code(403);
    echo json_encode(['error' => 'Akses ditolak']);
    exit;
}

$leadStmt = $pdo->prepare(
    'SELECT l.*, u.full_name AS assigned_sales_name,
            (SELECT COUNT(*) FROM followups f WHERE f.lead_id = l.lead_id) AS followups_count
     FROM leads l
     JOIN users u ON u.user_id = l.assigned_sales_id
     WHERE l.contact_id = :id
     ORDER BY l.created_at DESC'
);
$leadStmt->execute([':id' => $id]);

echo json_encode([
    'contact' => $contact,
    'leads' => $leadStmt->fetchAll(),
]);

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
$user = require_auth_json();
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID lead tidak valid']);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare(
    'SELECT l.*, c.contact_code, c.contact_person, c.company_name, c.phone AS contact_phone,
            c.whatsapp AS contact_whatsapp, c.lifecycle_status AS contact_lifecycle,
            u.full_name AS assigned_sales_name
     FROM leads l
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = l.assigned_sales_id
     WHERE l.lead_id = :id LIMIT 1'
);
$stmt->execute([':id' => $id]);
$lead = $stmt->fetch();

if (!$lead) {
    http_response_code(404);
    echo json_encode(['error' => 'Lead tidak ditemukan']);
    exit;
}

if ($user['role'] === 'Sales' && (int) $lead['assigned_sales_id'] !== (int) $user['user_id']) {
    http_response_code(403);
    echo json_encode(['error' => 'Akses ditolak']);
    exit;
}

$fuStmt = $pdo->prepare(
    'SELECT f.*, u.full_name AS created_by_name
     FROM followups f
     JOIN users u ON u.user_id = f.created_by
     WHERE f.lead_id = :id
     ORDER BY f.activity_datetime DESC'
);
$fuStmt->execute([':id' => $id]);

echo json_encode([
    'lead' => $lead,
    'followups' => $fuStmt->fetchAll(),
]);

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
$user = require_auth_json();
$q = trim((string) ($_GET['q'] ?? ''));

if (mb_strlen($q) < 2) {
    echo json_encode(['contacts' => [], 'leads' => []]);
    exit;
}

$pdo = get_db();
$isSales = $user['role'] === 'Sales';
$pattern = '%' . $q . '%';

$contactSql = 'SELECT contact_id, contact_code, company_name, contact_person, lifecycle_status, city
               FROM contacts
               WHERE (contact_code LIKE :q1 OR company_name LIKE :q2 OR contact_person LIKE :q3 OR email LIKE :q4 OR phone LIKE :q5)';
$cParams = [':q1' => $pattern, ':q2' => $pattern, ':q3' => $pattern, ':q4' => $pattern, ':q5' => $pattern];
if ($isSales) {
    $contactSql .= ' AND assigned_sales_id = :uid';
    $cParams[':uid'] = (int) $user['user_id'];
}
$contactSql .= ' ORDER BY updated_at DESC LIMIT 5';
$cStmt = $pdo->prepare($contactSql);
$cStmt->execute($cParams);

$leadSql = 'SELECT l.lead_id, l.lead_code, l.lead_title, l.pipeline_status, l.estimated_value,
                   c.company_name, c.contact_person
            FROM leads l
            JOIN contacts c ON c.contact_id = l.contact_id
            WHERE (l.lead_code LIKE :q1 OR l.lead_title LIKE :q2 OR l.product_or_service LIKE :q3 OR c.company_name LIKE :q4)';
$lParams = [':q1' => $pattern, ':q2' => $pattern, ':q3' => $pattern, ':q4' => $pattern];
if ($isSales) {
    $leadSql .= ' AND l.assigned_sales_id = :uid';
    $lParams[':uid'] = (int) $user['user_id'];
}
$leadSql .= ' ORDER BY l.updated_at DESC LIMIT 5';
$lStmt = $pdo->prepare($leadSql);
$lStmt->execute($lParams);

echo json_encode([
    'contacts' => $cStmt->fetchAll(),
    'leads' => $lStmt->fetchAll(),
]);

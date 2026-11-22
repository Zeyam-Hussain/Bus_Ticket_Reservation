<?php

include_once '../../config/core.php';
include_once '../../config/database.php';
include_once '../../config/validate_token.php';

if (($decoded_user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access denied. Admins only.']);
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Use GET method.']);
    exit();
}

try {
    $db = (new Database())->getConnection();
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = min(100, max(1, (int) ($_GET['limit'] ?? 20)));
    $where = ['1=1'];
    $params = [];
    foreach (['complaint_status', 'verification_status', 'severity'] as $field) {
        if (!empty($_GET[$field])) {
            $where[] = "c.$field = :$field";
            $params[":$field"] = strtoupper(trim((string) $_GET[$field]));
        }
    }
    if (!empty($_GET['search'])) {
        $where[] = '(c.complaint_reference ILIKE :search OR u.full_name ILIKE :search OR u.email ILIKE :search OR c.description ILIKE :search)';
        $params[':search'] = '%' . trim((string) $_GET['search']) . '%';
    }
    if (!empty($_GET['from'])) {
        $where[] = 'c.submitted_at::date >= :from_date';
        $params[':from_date'] = $_GET['from'];
    }
    if (!empty($_GET['to'])) {
        $where[] = 'c.submitted_at::date <= :to_date';
        $params[':to_date'] = $_GET['to'];
    }
    $clause = implode(' AND ', $where);
    $count = $db->prepare("SELECT COUNT(*) FROM complaints c JOIN users u ON u.user_id = c.user_id WHERE $clause");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $offset = ($page - 1) * $limit;
    $stmt = $db->prepare("SELECT c.complaint_id, c.complaint_reference, c.user_id, u.full_name, c.complaint_type,
        c.severity, c.incident_date, c.verification_status, c.complaint_status, c.admin_priority,
        c.submitted_at, c.assigned_admin_id, assigned.full_name AS assigned_admin,
        CONCAT(COALESCE(d.source_city, r.source_city), ' to ', COALESCE(d.destination_city, r.destination_city)) AS route,
        c.booking_id
        FROM complaints c JOIN users u ON u.user_id = c.user_id
        LEFT JOIN complaint_details d ON d.complaint_id = c.complaint_id
        LEFT JOIN route r ON r.route_id = c.route_id
        LEFT JOIN users assigned ON assigned.user_id = c.assigned_admin_id
        WHERE $clause ORDER BY c.submitted_at DESC LIMIT :limit OFFSET :offset");
    foreach ($params as $key => $value) $stmt->bindValue($key, $value);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $kpi = $db->query("SELECT COUNT(*) AS total,
        COUNT(*) FILTER (WHERE complaint_status = 'NEW') AS new_count,
        COUNT(*) FILTER (WHERE complaint_status = 'UNDER_REVIEW') AS under_review,
        COUNT(*) FILTER (WHERE verification_status = 'VERIFIED') AS verified,
        COUNT(*) FILTER (WHERE verification_status = 'UNVERIFIED') AS unverified,
        COUNT(*) FILTER (WHERE complaint_status = 'ESCALATED') AS escalated,
        COUNT(*) FILTER (WHERE complaint_status = 'RESOLVED') AS resolved
        FROM complaints")->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['status' => 'success', 'data' => $rows, 'pagination' => [
        'page' => $page, 'limit' => $limit, 'total' => $total, 'pages' => (int) ceil($total / $limit),
    ], 'kpis' => $kpi]);
} catch (Throwable $e) {
    error_log('Admin complaints list error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to load complaints.']);
}

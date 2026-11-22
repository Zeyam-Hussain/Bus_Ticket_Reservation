<?php

include_once '../../config/core.php';
include_once '../../config/database.php';
include_once '../../config/validate_token.php';

if (($decoded_user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access denied. Admins only.']);
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'PUT' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Use PUT or POST method.']);
    exit();
}
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$id = (int) ($data['complaint_id'] ?? 0);
$allowedStatus = ['NEW', 'UNDER_REVIEW', 'VERIFIED', 'UNVERIFIED', 'ESCALATED', 'RESOLVED', 'REJECTED'];
$allowedPriority = ['LOW', 'NORMAL', 'HIGH', 'URGENT'];
$status = strtoupper(trim((string) ($data['complaint_status'] ?? '')));
$priority = strtoupper(trim((string) ($data['admin_priority'] ?? '')));
if ($id < 1 || !in_array($status, $allowedStatus, true) || !in_array($priority, $allowedPriority, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Complaint, status, and priority are required and valid.']);
    exit();
}
try {
    $db = (new Database())->getConnection();
    $db->beginTransaction();
    $check = $db->prepare('SELECT complaint_status, admin_priority FROM complaints WHERE complaint_id = :id FOR UPDATE');
    $check->execute([':id' => $id]);
    if (!$check->fetch()) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Complaint not found.']);
        exit();
    }
    $resolution = trim((string) ($data['resolution_details'] ?? ''));
    $assigned = isset($data['assigned_admin_id']) && $data['assigned_admin_id'] !== '' ? (int) $data['assigned_admin_id'] : null;
    $update = $db->prepare("UPDATE complaints SET complaint_status = :status, admin_priority = :priority,
        assigned_admin_id = :assigned, resolution_details = NULLIF(:resolution, ''),
        resolved_at = CASE WHEN :status = 'RESOLVED' THEN CURRENT_TIMESTAMP ELSE NULL END,
        updated_at = CURRENT_TIMESTAMP WHERE complaint_id = :id");
    $update->execute([':status' => $status, ':priority' => $priority, ':assigned' => $assigned, ':resolution' => $resolution, ':id' => $id]);
    $activity = $db->prepare("INSERT INTO complaint_activity_logs (complaint_id, actor_user_id, action, details)
        VALUES (:id, :actor, 'ADMIN_UPDATE', CAST(:details AS JSONB))");
    $activity->execute([':id' => $id, ':actor' => (int) $decoded_user['user_id'], ':details' => json_encode([
        'status' => $status, 'priority' => $priority, 'assigned_admin_id' => $assigned, 'has_resolution_details' => $resolution !== '',
    ])]);
    $db->commit();
    echo json_encode(['status' => 'success', 'message' => 'Complaint updated.']);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Admin complaint update error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to update complaint.']);
}

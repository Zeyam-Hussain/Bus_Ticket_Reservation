<?php

include_once '../../config/core.php';
include_once '../../config/database.php';
include_once '../../config/validate_token.php';

if (($decoded_user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access denied. Admins only.']);
    exit();
}
$id = max(0, (int) ($_GET['id'] ?? 0));
if ($id < 1) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'A complaint id is required.']);
    exit();
}
try {
    $db = (new Database())->getConnection();
    $stmt = $db->prepare("SELECT c.*, u.full_name, u.email, u.phone, d.*, r.source_city AS route_source,
        r.destination_city AS route_destination, r.departure_time, b.registration_number,
        s.seat_number, assigned.full_name AS assigned_admin
        FROM complaints c JOIN users u ON u.user_id = c.user_id
        LEFT JOIN complaint_details d ON d.complaint_id = c.complaint_id
        LEFT JOIN route r ON r.route_id = c.route_id
        LEFT JOIN bus b ON b.bus_id = c.bus_id
        LEFT JOIN seat s ON s.seat_id = (SELECT seat_id FROM booking WHERE booking_id = c.booking_id LIMIT 1)
        LEFT JOIN users assigned ON assigned.user_id = c.assigned_admin_id
        WHERE c.complaint_id = :id");
    $stmt->execute([':id' => $id]);
    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$complaint) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Complaint not found.']);
        exit();
    }
    $logs = $db->prepare("SELECT l.*, u.full_name AS actor_name FROM complaint_activity_logs l
        LEFT JOIN users u ON u.user_id = l.actor_user_id WHERE l.complaint_id = :id ORDER BY l.created_at DESC");
    $logs->execute([':id' => $id]);
    $verification = $db->prepare("SELECT l.*, u.full_name AS attempted_by_name FROM complaint_verification_logs l
        LEFT JOIN users u ON u.user_id = l.attempted_by WHERE l.complaint_id = :id ORDER BY l.created_at DESC");
    $verification->execute([':id' => $id]);
    $attachments = $db->prepare('SELECT attachment_id, original_filename, mime_type, file_size, uploaded_at FROM complaint_attachments WHERE complaint_id = :id');
    $attachments->execute([':id' => $id]);
    echo json_encode(['status' => 'success', 'data' => [
        'complaint' => $complaint,
        'activity' => $logs->fetchAll(PDO::FETCH_ASSOC),
        'verification_history' => $verification->fetchAll(PDO::FETCH_ASSOC),
        'attachments' => $attachments->fetchAll(PDO::FETCH_ASSOC),
    ]]);
} catch (Throwable $e) {
    error_log('Admin complaint detail error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to load complaint details.']);
}

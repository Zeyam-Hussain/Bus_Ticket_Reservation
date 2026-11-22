<?php

include_once '../../config/core.php';
include_once '../../config/database.php';
include_once '../../config/validate_token.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Use POST method.']);
    exit();
}
$reference = trim((string) ($_POST['complaint_reference'] ?? ''));
$file = $_FILES['attachment'] ?? null;
$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
if ($reference === '' || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'A complaint reference and attachment are required.']);
    exit();
}
if ((int) $file['size'] < 1 || (int) $file['size'] > 10 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Attachments must be smaller than 10 MB.']);
    exit();
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!isset($allowed[$mime])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Only JPG, PNG, and PDF attachments are supported.']);
    exit();
}
try {
    $db = (new Database())->getConnection();
    $find = $db->prepare('SELECT complaint_id FROM complaints WHERE complaint_reference = :reference AND user_id = :user');
    $find->execute([':reference' => $reference, ':user' => (int) $decoded_user['user_id']]);
    $complaintId = $find->fetchColumn();
    if (!$complaintId) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Complaint not found.']);
        exit();
    }
    $directory = rtrim((string) get_env_var('COMPLAINT_UPLOAD_DIR', '/var/lib/allride/complaints'), '/');
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Complaint upload directory is unavailable.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $path)) throw new RuntimeException('Could not store attachment.');
    $insert = $db->prepare("INSERT INTO complaint_attachments (complaint_id, original_filename, storage_path, mime_type, file_size)
        VALUES (:id, :original, :path, :mime, :size)");
    $insert->execute([':id' => (int) $complaintId, ':original' => mb_substr(basename((string) $file['name']), 0, 255),
        ':path' => $path, ':mime' => $mime, ':size' => (int) $file['size']]);
    echo json_encode(['status' => 'success', 'message' => 'Attachment uploaded securely.']);
} catch (Throwable $e) {
    error_log('Complaint attachment error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Attachment upload failed.']);
}

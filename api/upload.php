<?php
require __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::err('POST required', 405);
}
if (empty($_FILES['model'])) {
    JsonResponse::err('No model file uploaded (expected field "model")');
}

$cfg  = $GLOBALS['APP_CONFIG'];
$file = $_FILES['model'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    JsonResponse::err('Upload error code ' . $file['error']);
}
if ($file['size'] > $cfg['max_upload_mb'] * 1024 * 1024) {
    JsonResponse::err('File exceeds size limit ('.$cfg['max_upload_mb'].' MB)');
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, $cfg['allowed_exts'], true)) {
    JsonResponse::err('Unsupported file type: .' . $ext);
}

$projectRaw = $_POST['project'] ?? '';
$project    = json_decode($projectRaw, true);
if (!is_array($project) || !isset($project['name'])) {
    JsonResponse::err('Project metadata missing or invalid');
}

try {
    $jobId = Job::create($project, $file['name'], $ext, (int)$file['size']);
} catch (Throwable $e) {
    JsonResponse::err('Database error: ' . $e->getMessage(), 500);
}

$dest = Paths::jobUpload($jobId) . '/model.' . $ext;
if (!move_uploaded_file($file['tmp_name'], $dest)) {
    Job::setStatus($jobId, 'failed', 'move_uploaded_file failed');
    JsonResponse::err('Failed to save uploaded file', 500);
}

Logger::info($jobId, "Uploaded {$file['name']} ({$file['size']} bytes) as $ext");

JsonResponse::ok([
    'job_id'   => $jobId,
    'filename' => $file['name'],
    'format'   => $ext,
    'size'     => (int)$file['size'],
]);

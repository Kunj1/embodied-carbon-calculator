<?php
require __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') JsonResponse::err('POST required', 405);

$jobId = $_GET['job_id'] ?? '';
$idx   = (int)($_GET['idx'] ?? 0);
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown or missing job_id', 404);
if ($idx < 1 || $idx > AlgoRegistry::count()) JsonResponse::err('Bad idx');

// Lockfile prevents the same algo being kicked off twice if the browser
// fires continue_run before status_poller has noticed the dedup signal.
$lockPath = Paths::lockFile($jobId) . '.' . $idx;
$lock = fopen($lockPath, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    JsonResponse::err('Algo already running for this idx', 409);
}

try {
    $status = ChunkedRunner::runOne($jobId, $idx);
    JsonResponse::ok($status);
} catch (Throwable $e) {
    Logger::err($jobId, "continue_run idx=$idx: " . $e->getMessage());
    JsonResponse::err($e->getMessage(), 500);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
    @unlink($lockPath);
}

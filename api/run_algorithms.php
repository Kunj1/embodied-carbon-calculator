<?php
require __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') JsonResponse::err('POST required', 405);

$jobId = $_GET['job_id'] ?? '';
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown or missing job_id', 404);

$pop   = max(20, min(300, (int)($_GET['pop']  ?? $GLOBALS['APP_CONFIG']['opt_defaults']['population_size'])));
$iter  = max(20, min(500, (int)($_GET['iter'] ?? $GLOBALS['APP_CONFIG']['opt_defaults']['max_iterations'])));
$seedQ = $_GET['seed'] ?? '';
$seed  = ($seedQ === '' || $seedQ === null) ? null : (int)$seedQ;

try {
    $status = ChunkedRunner::start($jobId, $pop, $iter, $seed);
} catch (Throwable $e) {
    Logger::err($jobId, 'run_algorithms: ' . $e->getMessage());
    JsonResponse::err($e->getMessage(), 500);
}
JsonResponse::ok($status);

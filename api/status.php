<?php
require __DIR__ . '/../lib/bootstrap.php';

$jobId = $_GET['job_id'] ?? '';
if (!$jobId) JsonResponse::err('job_id required');

$status = ChunkedRunner::readStatus($jobId);
if ($status === null) {
    // Job exists in DB but has no status.json yet (run hasn't started)
    if (Job::get($jobId)) {
        JsonResponse::ok([
            'job_id' => $jobId,
            'done'   => false,
            'next'   => false,
            'percent' => 0,
            'message' => 'Run not started yet',
        ]);
    }
    JsonResponse::err('Unknown job', 404);
}
JsonResponse::ok($status);

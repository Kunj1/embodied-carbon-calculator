<?php
require __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') JsonResponse::err('POST required', 405);

$jobId = $_GET['job_id'] ?? '';
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown job', 404);

$dir = Paths::jobCharts($jobId);
$saved = [];
foreach (['chart-comparison', 'chart-convergence', 'chart-pareto'] as $name) {
    if (!isset($_FILES[$name])) continue;
    $f = $_FILES[$name];
    if ($f['error'] !== UPLOAD_ERR_OK) continue;
    if ($f['size'] > 4 * 1024 * 1024) continue;            // 4 MB cap per chart
    $ok = move_uploaded_file($f['tmp_name'], "$dir/$name.png");
    if ($ok) $saved[] = $name;
}
JsonResponse::ok(['saved' => $saved, 'dir' => $dir]);

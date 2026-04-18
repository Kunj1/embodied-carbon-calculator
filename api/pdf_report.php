<?php
require __DIR__ . '/../lib/bootstrap.php';

@ini_set('memory_limit', $GLOBALS['APP_CONFIG']['pdf_memory_mb'] . 'M');
@set_time_limit(60);

$jobId = $_GET['job_id'] ?? '';
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown job', 404);

try {
    $rb   = new ReportBuilder($jobId);
    $path = $rb->build();
} catch (Throwable $e) {
    Logger::err($jobId, 'PDF build: ' . $e->getMessage());
    JsonResponse::err('PDF generation failed: ' . $e->getMessage(), 500);
}

if (!is_file($path)) JsonResponse::err('PDF file missing', 500);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="carbon_report_' . substr($jobId, 0, 8) . '.pdf"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: no-store');
readfile($path);
exit;

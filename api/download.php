<?php
require __DIR__ . '/../lib/bootstrap.php';

$jobId = $_GET['job_id'] ?? '';
$type  = $_GET['type']   ?? 'csv';
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown job', 404);

switch ($type) {
    case 'pdf':  servePdf($jobId);  break;
    case 'csv':  serveCsv($jobId);  break;
    case 'json': serveJsonZip($jobId); break;
    default: JsonResponse::err('Unknown type (use csv|json|pdf)');
}

// ---------------------------------------------------------------- handlers
function servePdf(string $jobId): void
{
    $path = Paths::jobResults($jobId) . '/report.pdf';
    if (!is_file($path)) JsonResponse::err('PDF not generated yet — open Report tab first', 404);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="carbon_report_' . substr($jobId, 0, 8) . '.pdf"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

function serveCsv(string $jobId): void
{
    $rows = Db::fetchAll(
        "SELECT algo_name, algo_idx, status, exec_time_s, hypervolume,
                best_carbon, best_cost, pareto_count
         FROM algo_runs WHERE job_id = ? ORDER BY algo_idx",
        [$jobId]
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="carbon_results_' . substr($jobId, 0, 8) . '.csv"');
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['algo_idx','algo_name','status','exec_time_s','hypervolume',
                  'best_carbon_kgCO2e','best_cost_usd','pareto_count']);
    foreach ($rows as $r) {
        fputcsv($fp, [
            $r['algo_idx'], $r['algo_name'], $r['status'],
            $r['exec_time_s'], $r['hypervolume'],
            $r['best_carbon'], $r['best_cost'], $r['pareto_count'],
        ]);
    }
    fclose($fp);
    exit;
}

function serveJsonZip(string $jobId): void
{
    $tmpZip = tempnam(sys_get_temp_dir(), 'ecc_');
    $zip = new ZipArchive();
    if ($zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
        JsonResponse::err('Failed to create ZIP', 500);
    }

    $resultsDir = Paths::jobResults($jobId);
    if (is_dir($resultsDir)) {
        foreach (glob($resultsDir . '/*.json') as $f) {
            $zip->addFile($f, basename($f));
        }
        // Include status.json too
        $statusPath = Paths::statusFile($jobId);
        if (is_file($statusPath)) $zip->addFile($statusPath, 'status.json');
    }

    // Manifest with job metadata
    $job = Job::get($jobId);
    $manifest = [
        'job_id' => $jobId,
        'job'    => $job,
        'algo_runs' => Db::fetchAll('SELECT * FROM algo_runs WHERE job_id = ? ORDER BY algo_idx', [$jobId]),
    ];
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
    $zip->close();

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="carbon_results_' . substr($jobId, 0, 8) . '.zip"');
    header('Content-Length: ' . filesize($tmpZip));
    readfile($tmpZip);
    @unlink($tmpZip);
    exit;
}

<?php
require __DIR__ . '/../lib/bootstrap.php';

$jobId = $_GET['job_id'] ?? '';
if (!$jobId) JsonResponse::err('job_id required');

$job = Job::get($jobId);
if (!$job) JsonResponse::err('Unknown job', 404);

// Pull elements + their baseline assignments.
$elements = Db::fetchAll(
    'SELECT id AS element_id, element_idx AS idx, type, name, volume_m3, area_m2
     FROM elements WHERE job_id = ? ORDER BY element_idx',
    [$jobId]
);
if (!$elements) JsonResponse::err('No parsed elements; run parse_model.php first', 400);

$rows = Db::fetchAll(
    "SELECT element_id, material_key, thickness_mm
     FROM materials_assigned
     WHERE job_id = ? AND assignment_type = 'baseline'",
    [$jobId]
);
$assignments = [];
foreach ($rows as $r) {
    $assignments[(int)$r['element_id']] = [
        'material_key' => $r['material_key'],
        'thickness_mm' => (float)$r['thickness_mm'],
    ];
}

// If user never confirmed assignments, fall back to per-type defaults.
if (!$assignments) {
    foreach ($elements as $el) {
        $assignments[(int)$el['element_id']] = [
            'material_key' => IceLookup::defaultMaterialFor($el['type']),
            'thickness_mm' => IceLookup::defaultThickness($el['type']),
        ];
    }
}

$cfg     = $GLOBALS['APP_CONFIG']['carbon'];
$stages  = explode(',', (string)$job['lifecycle_stages']);
$result  = LifecycleCalc::computeJob($elements, $assignments, [
    'distance_km' => $cfg['default_transport_distance_km'],
    'waste_pct'   => $cfg['install_waste_pct'],
    'stages'      => $stages,
]);

// Persist baseline.json (full breakdown) + algo_runs row tagged 'baseline'.
$baselinePath = Paths::jobResults($jobId) . '/baseline.json';
file_put_contents($baselinePath, json_encode($result, JSON_PRETTY_PRINT));

Db::exec(
    "INSERT INTO algo_runs
        (job_id, algo_name, algo_idx, status, started_at, finished_at, exec_time_s,
         best_carbon, best_cost, result_path)
     VALUES (?, 'baseline', 0, 'done', NOW(), NOW(), 0, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
        finished_at = NOW(), best_carbon = VALUES(best_carbon),
        best_cost   = VALUES(best_cost), result_path = VALUES(result_path)",
    [
        $jobId,
        $result['total'],
        $result['total_cost_usd'],
        'storage/results/' . $jobId . '/baseline.json',
    ]
);

Job::setStatus($jobId, 'baseline_done');
Logger::info($jobId, 'Baseline carbon: ' . round($result['total'], 1) . ' kgCO2e');

// Drop heavy element-level breakdown from the API response (kept in baseline.json on disk)
unset($result['by_element']);

JsonResponse::ok($result);

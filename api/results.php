<?php
require __DIR__ . '/../lib/bootstrap.php';

$jobId = $_GET['job_id'] ?? '';
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown or missing job_id', 404);

$rows = Db::fetchAll(
    "SELECT algo_name, algo_idx, best_carbon, best_cost, exec_time_s, hypervolume,
            pareto_count, result_path
     FROM algo_runs
     WHERE job_id = ? AND algo_name <> 'baseline' AND status = 'done'
     ORDER BY algo_idx",
    [$jobId]
);

if (!$rows) JsonResponse::err('No completed algorithm runs for this job yet', 400);

// Load full per-algo result JSON (convergence, pareto, decisions) from disk.
$root = Paths::root();
$algos = [];
foreach ($rows as $r) {
    $payload = [
        'best_carbon'  => (float)$r['best_carbon'],
        'best_cost'    => (float)$r['best_cost'],
        'exec_time_s'  => (float)$r['exec_time_s'],
        'hypervolume'  => (float)$r['hypervolume'],
        'pareto_count' => (int)$r['pareto_count'],
        'convergence'  => [],
        'pareto'       => [],
    ];
    if (!empty($r['result_path'])) {
        $abs = $root . '/' . $r['result_path'];
        if (is_file($abs)) {
            $j = json_decode(file_get_contents($abs), true);
            if (is_array($j)) {
                $payload['convergence'] = $j['convergence'] ?? [];
                $payload['pareto']      = $j['pareto']      ?? [];
            }
        }
    }
    $algos[$r['algo_name']] = $payload;
}

// Composite ranking (lower score = better)
$weights = $GLOBALS['APP_CONFIG']['ranking_weights'];
$cs = array_column($rows, 'best_carbon');
$ks = array_column($rows, 'best_cost');
$ts = array_column($rows, 'exec_time_s');
$cMin = min($cs); $cMax = max($cs); $cRange = max($cMax - $cMin, 1e-9);
$kMin = min($ks); $kMax = max($ks); $kRange = max($kMax - $kMin, 1e-9);
$tMin = min($ts); $tMax = max($ts); $tRange = max($tMax - $tMin, 1e-9);

$ranking = [];
foreach ($rows as $r) {
    $nc = ((float)$r['best_carbon'] - $cMin) / $cRange;
    $nk = ((float)$r['best_cost']   - $kMin) / $kRange;
    $nt = ((float)$r['exec_time_s'] - $tMin) / $tRange;
    $score = $weights['carbon'] * $nc + $weights['cost'] * $nk + $weights['time'] * $nt;
    $ranking[] = [
        'algo_name'    => $r['algo_name'],
        'best_carbon'  => (float)$r['best_carbon'],
        'best_cost'    => (float)$r['best_cost'],
        'exec_time_s'  => (float)$r['exec_time_s'],
        'hypervolume'  => (float)$r['hypervolume'],
        'pareto_count' => (int)$r['pareto_count'],
        'score'        => round($score, 4),
    ];
}
usort($ranking, fn($a, $b) => $a['score'] <=> $b['score']);

// Baseline (if available)
$baseline = Db::fetchOne(
    "SELECT best_carbon, best_cost FROM algo_runs WHERE job_id = ? AND algo_name = 'baseline'",
    [$jobId]
);

JsonResponse::ok([
    'job_id'   => $jobId,
    'algos'    => $algos,
    'ranking'  => $ranking,
    'baseline' => $baseline ? [
        'best_carbon' => (float)$baseline['best_carbon'],
        'best_cost'   => (float)$baseline['best_cost'],
    ] : null,
    'weights'  => $weights,
]);

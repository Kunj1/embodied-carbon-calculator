<?php
require __DIR__ . '/../lib/bootstrap.php';

$jobId = $_GET['job_id'] ?? '';
if (!$jobId) JsonResponse::err('job_id required');

$job = Job::get($jobId);
if (!$job) JsonResponse::err('Unknown job', 404);

$ext   = $job['model_format'];
$path  = Paths::jobUpload($jobId) . '/model.' . $ext;
if (!is_file($path)) JsonResponse::err('Model file missing on disk', 500);

try {
    switch ($ext) {
        case 'obj':
            $parsed = ObjParser::parseFile($path);
            break;
        case 'gltf':
            $parsed = GltfParser::parseFile($path);
            break;
        case 'ifc':
            $parsed = IfcParser::parseFile($path);
            break;
        default:
            JsonResponse::err('Unknown format: ' . $ext);
    }
} catch (Throwable $e) {
    Logger::err($jobId, 'Parse failed: ' . $e->getMessage());
    Job::setStatus($jobId, 'failed', $e->getMessage());
    JsonResponse::err('Parse error: ' . $e->getMessage(), 500);
}

// Persist raw geometry blob for the optimization layer to re-use
if ($ext === 'obj') {
    ObjParser::writeRawJson($jobId, $parsed);
}

// Persist element rows. Replace any prior parse for this job.
$pdo = Db::pdo();
$pdo->beginTransaction();
try {
    Db::exec('DELETE FROM elements WHERE job_id = ?', [$jobId]);
    $stmt = $pdo->prepare(
        'INSERT INTO elements (job_id, element_idx, type, name, volume_m3, area_m2, source_ref)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($parsed['elements'] as $el) {
        $stmt->execute([
            $jobId, $el['idx'], $el['type'], $el['name'],
            $el['volume_m3'], $el['area_m2'], $el['source_ref'] ?? null
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    Logger::err($jobId, 'Element persist failed: ' . $e->getMessage());
    JsonResponse::err('DB error: ' . $e->getMessage(), 500);
}

// Re-fetch with element_id PKs
$rows = Db::fetchAll(
    'SELECT id AS element_id, element_idx AS idx, type, name, volume_m3, area_m2, source_ref
     FROM elements WHERE job_id = ? ORDER BY element_idx',
    [$jobId]
);

Job::setStatus($jobId, 'parsed');
Logger::info($jobId, 'Parsed ' . count($rows) . ' elements (' . $ext . ')');

$resp = [
    'job_id'        => $jobId,
    'format'        => $parsed['format'],
    'vertex_count'  => $parsed['vertex_count'] ?? null,
    'element_count' => count($rows),
    'elements'      => $rows,
];
if (!empty($parsed['unmapped'])) $resp['unmapped'] = $parsed['unmapped'];

JsonResponse::ok($resp);

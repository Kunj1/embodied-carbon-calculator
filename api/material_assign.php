<?php
require __DIR__ . '/../lib/bootstrap.php';

$jobId = $_GET['job_id'] ?? '';
if (!$jobId) JsonResponse::err('job_id required');
if (!Job::get($jobId)) JsonResponse::err('Unknown job', 404);

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || !isset($body['assignments']) || !is_array($body['assignments'])) {
    JsonResponse::err('Missing or malformed body (need {assignments:[...]})');
}

$pdo = Db::pdo();
$pdo->beginTransaction();
try {
    Db::exec(
        "DELETE FROM materials_assigned WHERE job_id = ? AND assignment_type = 'baseline'",
        [$jobId]
    );
    $stmt = $pdo->prepare(
        "INSERT INTO materials_assigned
            (job_id, element_id, material_key, thickness_mm, manual_override, assignment_type)
         VALUES (?, ?, ?, ?, ?, 'baseline')"
    );
    foreach ($body['assignments'] as $a) {
        if (!isset($a['element_id'], $a['material_key'])) continue;
        $stmt->execute([
            $jobId,
            (int)$a['element_id'],
            (string)$a['material_key'],
            (float)($a['thickness_mm'] ?? IceLookup::defaultThickness($a['type'] ?? 'other')),
            !empty($a['manual_override']) ? 1 : 0,
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    JsonResponse::err('DB error: ' . $e->getMessage(), 500);
}

Job::setStatus($jobId, 'assigned');
Logger::info($jobId, 'Saved ' . count($body['assignments']) . ' baseline material assignments');
JsonResponse::ok(['count' => count($body['assignments'])]);

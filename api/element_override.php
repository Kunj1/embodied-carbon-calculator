<?php
require __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') JsonResponse::err('POST required', 405);

$jobId = $_GET['job_id'] ?? '';
if (!$jobId || !Job::get($jobId)) JsonResponse::err('Unknown or missing job_id', 404);

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || !isset($body['overrides']) || !is_array($body['overrides'])) {
    JsonResponse::err('Body must be {overrides: [{element_id, type?, volume_m3?, area_m2?}, ...]}');
}

$pdo = Db::pdo();
$pdo->beginTransaction();
try {
    foreach ($body['overrides'] as $o) {
        if (empty($o['element_id'])) continue;
        $sets = []; $params = [];
        if (isset($o['type']))      { $sets[] = 'type = ?';      $params[] = (string)$o['type']; }
        if (isset($o['volume_m3'])) { $sets[] = 'volume_m3 = ?'; $params[] = (float)$o['volume_m3']; }
        if (isset($o['area_m2']))   { $sets[] = 'area_m2 = ?';   $params[] = (float)$o['area_m2']; }
        if (empty($sets)) continue;
        $params[] = (int)$o['element_id'];
        $params[] = $jobId;
        Db::exec(
            'UPDATE elements SET ' . implode(', ', $sets) . ' WHERE id = ? AND job_id = ?',
            $params
        );
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    JsonResponse::err('DB error: ' . $e->getMessage(), 500);
}
Logger::info($jobId, 'Saved ' . count($body['overrides']) . ' element overrides');
JsonResponse::ok(['count' => count($body['overrides'])]);

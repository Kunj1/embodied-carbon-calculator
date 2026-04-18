<?php
require __DIR__ . '/../lib/bootstrap.php';

// Delete jobs older than cleanup_days. Triggerable manually from the UI or
// via a webhost cron (hourly cron beats nothing).
//
// Removes: jobs row (CASCADEs elements/materials_assigned/algo_runs),
// /storage/uploads/{id}, /storage/jobs/{id}, /storage/results/{id},
// /storage/logs/{id}.log.

$days = max(1, (int)($GLOBALS['APP_CONFIG']['cleanup_days'] ?? 30));
$confirm = $_GET['confirm'] ?? '';
if ($confirm !== 'yes') {
    // Dry run: just report what would be deleted.
    $rows = Db::fetchAll(
        'SELECT id, created_at FROM jobs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
        [$days]
    );
    JsonResponse::ok([
        'mode' => 'dry-run',
        'days' => $days,
        'eligible' => array_map(fn($r) => $r['id'] . ' (' . $r['created_at'] . ')', $rows),
        'count' => count($rows),
        'note' => 'Re-run with ?confirm=yes to actually delete.',
    ]);
}

$rows = Db::fetchAll(
    'SELECT id FROM jobs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
    [$days]
);
$deleted = 0;
foreach ($rows as $r) {
    $id = $r['id'];
    foreach ([
        Paths::root() . '/storage/uploads/' . $id,
        Paths::root() . '/storage/jobs/'    . $id,
        Paths::root() . '/storage/results/' . $id,
    ] as $dir) {
        if (is_dir($dir)) rrmdir($dir);
    }
    @unlink(Paths::root() . '/storage/logs/' . $id . '.log');
    Db::exec('DELETE FROM jobs WHERE id = ?', [$id]);
    $deleted++;
}
JsonResponse::ok(['mode' => 'deleted', 'count' => $deleted]);

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = $dir . '/' . $f;
        is_dir($p) ? rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}

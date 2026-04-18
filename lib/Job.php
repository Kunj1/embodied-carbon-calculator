<?php
declare(strict_types=1);

class Job
{
    public static function create(array $project, string $filename, string $format, int $size): string
    {
        $id = Uuid::v4();
        $stages = is_array($project['lifecycle_stages'] ?? null)
            ? implode(',', $project['lifecycle_stages'])
            : (string)($project['lifecycle_stages'] ?? 'A1,A2,A3,A4,A5');
        Db::exec(
            'INSERT INTO jobs (id, status, model_filename, model_format, model_size_bytes,
                               building_type, location, lifecycle_stages)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, 'uploaded', $filename, $format, $size,
             $project['building_type'] ?? null,
             $project['location'] ?? null,
             $stages]
        );
        return $id;
    }

    public static function get(string $id): ?array
    {
        return Db::fetchOne('SELECT * FROM jobs WHERE id = ?', [$id]);
    }

    public static function setStatus(string $id, string $status, ?string $err = null): void
    {
        Db::exec(
            'UPDATE jobs SET status = ?, error_message = ?, updated_at = NOW() WHERE id = ?',
            [$status, $err, $id]
        );
    }

    public static function setProgress(string $id, int $idx, int $total, float $pct, ?string $algo): void
    {
        Db::exec(
            'UPDATE jobs SET current_algo_idx = ?, total_algos = ?, percent = ?, current_algo = ?,
                              updated_at = NOW() WHERE id = ?',
            [$idx, $total, round($pct, 2), $algo, $id]
        );
    }

    public static function setSeed(string $id, int $seed): void
    {
        Db::exec('UPDATE jobs SET seed = ? WHERE id = ?', [$seed, $id]);
    }
}

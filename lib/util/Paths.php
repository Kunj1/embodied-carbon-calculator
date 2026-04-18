<?php
declare(strict_types=1);

class Paths
{
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function ensure(string $dir): string
    {
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException("Could not create directory: $dir");
            }
        }
        return $dir;
    }

    public static function jobUpload(string $jobId): string
    {
        return self::ensure(self::root() . '/storage/uploads/' . $jobId);
    }
    public static function jobJob(string $jobId): string
    {
        return self::ensure(self::root() . '/storage/jobs/' . $jobId);
    }
    public static function jobResults(string $jobId): string
    {
        return self::ensure(self::root() . '/storage/results/' . $jobId);
    }
    public static function jobCharts(string $jobId): string
    {
        return self::ensure(self::root() . '/storage/results/' . $jobId . '/charts');
    }
    public static function jobLog(string $jobId): string
    {
        self::ensure(self::root() . '/storage/logs');
        return self::root() . '/storage/logs/' . $jobId . '.log';
    }
    public static function statusFile(string $jobId): string
    {
        return self::jobJob($jobId) . '/status.json';
    }
    public static function lockFile(string $jobId): string
    {
        return self::jobJob($jobId) . '/run.lock';
    }
}

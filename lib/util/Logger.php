<?php
declare(strict_types=1);

class Logger
{
    public static function log(string $jobId, string $level, string $msg): void
    {
        $line = '[' . date('Y-m-d H:i:s') . '] [' . $level . '] ' . $msg . "\n";
        @file_put_contents(Paths::jobLog($jobId), $line, FILE_APPEND);
    }
    public static function info(string $jobId, string $msg): void { self::log($jobId, 'INFO', $msg); }
    public static function warn(string $jobId, string $msg): void { self::log($jobId, 'WARN', $msg); }
    public static function err(string $jobId, string $msg): void  { self::log($jobId, 'ERR',  $msg); }
}

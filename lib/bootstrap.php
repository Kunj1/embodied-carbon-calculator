<?php
// Bootstrap: error handling, config, autoloader.
// Every /api/*.php script begins with: require __DIR__ . '/../lib/bootstrap.php';

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Load app config into a global for legacy-style access.
$GLOBALS['APP_CONFIG'] = require __DIR__ . '/../config/app.php';

// Simple autoloader: resolves bare ClassName -> first match in lib/* or algorithms/*.
// Folder structure is flat enough that names are unique by convention.
spl_autoload_register(function ($class) {
    static $map = null;
    if ($map === null) {
        $map = [];
        $bases = [__DIR__, dirname(__DIR__) . '/algorithms'];
        foreach ($bases as $base) {
            if (!is_dir($base)) continue;
            $rii = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($rii as $f) {
                if (!$f->isFile() || $f->getExtension() !== 'php') continue;
                $name = $f->getBasename('.php');
                // First write wins; we treat /lib/ as canonical.
                if (!isset($map[$name])) {
                    $map[$name] = $f->getPathname();
                }
            }
        }
    }
    if (isset($map[$class])) {
        require_once $map[$class];
    }
});

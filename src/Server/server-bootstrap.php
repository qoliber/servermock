<?php

declare(strict_types=1);

/**
 * Bootstrap script for running ServerMock server as a subprocess.
 * Usage: php server-bootstrap.php <host> <port>
 */

// Find autoloader
$autoloadPaths = [
    __DIR__ . '/../../vendor/autoload.php',
    __DIR__ . '/../../../../autoload.php',
];

$autoloaderFound = false;
foreach ($autoloadPaths as $autoloadPath) {
    if (file_exists($autoloadPath)) {
        require $autoloadPath;
        $autoloaderFound = true;
        break;
    }
}

if (!$autoloaderFound) {
    fwrite(STDERR, "Could not find autoloader\n");
    exit(1);
}

$host = $argv[1] ?? '127.0.0.1';
$port = (int) ($argv[2] ?? 0);

$server = new \Qoliber\ServerMock\Server\ServerProcess();
$server->run($host, $port);

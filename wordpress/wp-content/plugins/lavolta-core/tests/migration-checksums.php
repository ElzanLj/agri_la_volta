<?php

declare(strict_types=1);

/*
 * Development tool: rewrites migrations/CHECKSUMS. Run it only after ADDING a migration: a released file
 * is never changed.
 *
 *   php tests/migration-checksums.php
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/Database/Migrator.php';

$directory = dirname(__DIR__) . '/migrations';
$lines = "# sha256 of every released migration (line endings normalised). See tests/migration-checksums.php.\n";
foreach (glob($directory . '/*.sql') ?: [] as $path) {
    $lines .= LaVolta\Database\Migrator::checksum($path) . '  ' . basename($path, '.sql') . "\n";
}
file_put_contents($directory . '/CHECKSUMS', $lines);
echo $lines;

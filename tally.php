<?php

declare(strict_types=1);

use Tally\Configuration;

// The Tally benchmarks (bench/Tally/): the embedded stores, counted.
// BENCH_DB_DIR is where compose keeps the embedded databases, the templates the
// cases copy (bench/Tally/Template.php).
return Configuration::create()
    ->withPaths([__DIR__ . '/bench/Tally'])
    ->withEnvironmentVariables(['PATH', 'HOME', 'TMPDIR', 'LANG', 'LC_ALL', 'PHPRC', 'PHP_INI_SCAN_DIR', 'BENCH_DB_DIR']);

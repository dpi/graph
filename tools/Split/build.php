<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

/*
 * Builds split.phar from split.php and src/.
 *
 *   php -d phar.readonly=0 tools/Split/build.php <output file>
 */

$output = $argv[1] ?? null;
if (!is_string($output) || '' === $output) {
    fwrite(\STDERR, "Usage: php -d phar.readonly=0 build.php <output file>\n");
    exit(2);
}
if (!is_dir(dirname($output)) && !mkdir(dirname($output), recursive: true)) {
    fwrite(\STDERR, "Could not create the folder of {$output}.\n");
    exit(1);
}
if (is_file($output)) {
    unlink($output);
}

$phar = new Phar($output, alias: 'split.phar');
$phar->startBuffering();
$phar->addFile(__DIR__ . '/split.php', 'split.php');
$files = glob(__DIR__ . '/src/*.php');
if (false === $files || [] === $files) {
    fwrite(\STDERR, "No files in src/.\n");
    exit(1);
}
foreach ($files as $file) {
    $phar->addFile($file, 'src/' . basename($file));
}
$phar->setStub("#!/usr/bin/env php\n<?php\nPhar::mapPhar('split.phar');\nrequire 'phar://split.phar/split.php';\n__HALT_COMPILER();\n");
$phar->stopBuffering();

echo "Built {$output}.\n";

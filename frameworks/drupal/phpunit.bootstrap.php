<?php

/**
 * @file
 * Loads phpunit.env, then bootstraps as core does.
 *
 * Paratest's own process runs this too, without a TEST_TOKEN, and its workers
 * inherit what the shell set; Dotenv lets a later load replace what an earlier one
 * set (SYMFONY_DOTENV_VARS), so each worker has its own values.
 */

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

(new Dotenv())->usePutenv()->load(__DIR__ . '/phpunit.env');

// SIMPLETEST_DB's SQLite file is in here, relative to web/; the directory is made by the
// first functional test, which a kernel test may well come before. Workers
// starting at once may race to make the directory.
$simpletest = __DIR__ . '/web/sites/simpletest';
if (!\is_dir($simpletest) && !@\mkdir($simpletest, 0775, TRUE) && !\is_dir($simpletest)) {
  throw new \RuntimeException("Cannot make {$simpletest}");
}

require __DIR__ . '/web/core/tests/bootstrap.php';

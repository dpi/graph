<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

// doctrine/deprecations reports each deprecation once per process. When that
// once is in a setUpBeforeClass(), PHPUnit does not attribute the deprecation
// to a test and every later call is swallowed, so report every call
// (DOCTRINE_DEPRECATIONS=trigger in phpunit.xml.dist turns deprecations on).
Doctrine\Deprecations\Deprecation::withoutDeduplication();

// The servers the tests run against: the compose stack (compose.yaml). The php
// container of the stack sets these variables to the service names; anywhere
// else, such as the host, the variables default to the ports compose publishes
// on localhost. A variable that is already set, even empty, is left alone.
// Every paratest worker runs this code, so every worker agrees.
foreach ([
    'GRAPH_TEST_DATABASE_URL' => sprintf('mysql://app:secret@127.0.0.1:%s/app', getenv('MARIADB_PORT') ?: '3306'),
    'FALKORDB_TEST_HOST' => '127.0.0.1',
    'NEO4J_TEST_URL' => 'bolt://neo4j:secret-password@127.0.0.1:7687',
    'VALKEY_TEST_HOST' => '127.0.0.1',
    'VALKEY_TEST_PORT' => getenv('VALKEY_PORT') ?: '6380',
    'YOUTRACKDB_TEST_URL' => sprintf('youtrackdb://root:secret@127.0.0.1:%s/contract_test', getenv('YOUTRACKDB_PORT') ?: '8182'),
] as $name => $default) {
    if (false === getenv($name)) {
        putenv("{$name}={$default}");
        $_ENV[$name] = $_SERVER[$name] = $default;
    }
}

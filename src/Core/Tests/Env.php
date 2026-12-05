<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests;

/**
 * The environment variables that point the tests at the servers.
 *
 * phpunit.bootstrap.php sets each variable for the compose stack on the host,
 * and compose.yaml sets the variables in the php container.
 */
final class Env
{
    /**
     * The value of the variable, or null when the variable is unset or empty.
     */
    public static function get(string $name): ?string
    {
        $value = getenv($name);

        return false === $value || '' === $value ? null : $value;
    }

    /**
     * The value of the variable.
     *
     * A test that needs a server fails without the value, rather than skipping.
     */
    public static function require(string $name): string
    {
        return self::get($name) ?? throw new \LogicException("{$name} is not set: see phpunit.bootstrap.php");
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Adapter;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Drupal\Core\Database\Database;

/**
 * Builds a SqlAdapter on a database connection from settings.php.
 *
 * The DSN host is the connection key. For example, `drupal://default` uses the
 * `default` connection, and `drupal://migrate` uses the `migrate` connection.
 * An empty host (`drupal://`) also uses the `default` connection.
 *
 * The adapter opens a separate Doctrine DBAL connection from the Drupal
 * connection info, because DBAL cannot share the Drupal PDO handle.
 *
 * The graph tables are named graph_*. When the Drupal tables have a prefix, the
 * graph tables use the prefix as a namespace (graph_<prefix>_*). Each site
 * sharing a database then has separate graph tables, for example a test site
 * and the site the test runs on. The namespace is the prefix in lower case,
 * with trailing underscores removed (`site_` becomes `site`).
 */
#[Adapter\Factory\AsGraphAdapter(
    label: 'Drupal database',
    schemes: ['drupal'],
    dsn: 'drupal://default',
    packages: ['doctrine/dbal' => DriverManager::class],
)]
final class DrupalAdapterFactory implements Adapter\Factory\GraphAdapterFactoryInterface
{
    public function supports(Adapter\Factory\Dsn $dsn): bool
    {
        return 'drupal' === $dsn->getScheme();
    }

    public function create(Adapter\Factory\Dsn $dsn): Doctrine\SqlAdapter
    {
        $key = '' === $dsn->getHost() ? 'default' : $dsn->getHost();
        $info = Database::getConnectionInfo($key)['default'] ?? null;
        if (!is_array($info)) {
            throw new \InvalidArgumentException(sprintf('There is no "%s" database connection in settings.php', $key));
        }

        $adapter = new Doctrine\SqlAdapter(DriverManager::getConnection(self::params($info)));
        $namespace = self::namespace($info);

        return null === $namespace ? $adapter : $adapter->withNamespace($namespace);
    }

    /**
     * Gets the graph namespace from the Drupal table prefix.
     *
     * Returns null when the connection info has no table prefix.
     *
     * @param array<array-key, mixed> $info
     */
    public static function namespace(array $info): ?string
    {
        $prefix = is_string($info['prefix'] ?? null) ? rtrim(strtolower($info['prefix']), '_') : '';

        if ('' === $prefix) {
            return null;
        }
        if (1 !== preg_match(Doctrine\SqlAdapter::NAMESPACE_PATTERN, $prefix)) {
            throw new \InvalidArgumentException(sprintf('The table prefix "%s" is not a graph namespace: a lower-case letter then up to 31 lower-case letters, digits or underscores', $prefix));
        }

        return $prefix;
    }

    /**
     * Doctrine DBAL connection parameters from Drupal's connection info.
     *
     * @param array<array-key, mixed> $info
     *
     * @return array{driver: 'pdo_mysql'|'pdo_pgsql'|'pdo_sqlite', host?: string, port?: int, dbname?: string, user?: string, password?: string, path?: string, charset?: string}
     */
    public static function params(array $info): array
    {
        $string = static fn (string $key): string => is_scalar($info[$key] ?? null) ? (string) $info[$key] : '';

        return match ($string('driver')) {
            'mysql' => array_filter([
                'driver' => 'pdo_mysql',
                'host' => $string('host'),
                'port' => '' === $string('port') ? null : (int) $string('port'),
                'dbname' => $string('database'),
                'user' => $string('username'),
                'password' => $string('password'),
                'charset' => 'utf8mb4',
            ], static fn (mixed $value): bool => null !== $value && '' !== $value),
            'pgsql' => array_filter([
                'driver' => 'pdo_pgsql',
                'host' => $string('host'),
                'port' => '' === $string('port') ? null : (int) $string('port'),
                'dbname' => $string('database'),
                'user' => $string('username'),
                'password' => $string('password'),
            ], static fn (mixed $value): bool => null !== $value && '' !== $value),
            'sqlite' => ['driver' => 'pdo_sqlite', 'path' => $string('database')],
            default => throw new \InvalidArgumentException(sprintf('The drupal:// graph connection supports the mysql, pgsql and sqlite database drivers, not "%s"', $string('driver'))),
        };
    }
}

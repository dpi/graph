<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Factory;

use Dpi\Graph\Adapter;

final class GraphAdapterFactory implements GraphAdapterFactoryInterface
{
    public const NAMESPACE_OPTION = 'namespace';

    public const ID_PROPERTY_OPTION = 'id_property';

    /**
     * @param iterable<GraphAdapterFactoryInterface> $factories
     */
    public function __construct(
        private readonly iterable $factories,
    ) {
    }

    public function create(Dsn $dsn): Adapter\GraphAdapterInterface
    {
        foreach ($this->factories as $factory) {
            if ($factory->supports($dsn)) {
                $missing = AsGraphAdapter::of($factory)?->missing() ?? [];
                if ([] !== $missing) {
                    throw new \LogicException(sprintf('The graph adapter for the DSN scheme "%s" needs %s, which is not installed', $dsn->getScheme(), implode(', ', $missing)));
                }

                [$namespace, $idProperty] = [self::option($dsn, self::NAMESPACE_OPTION, 'namespace'), self::option($dsn, self::ID_PROPERTY_OPTION, 'property')];
                $adapter = $factory->create($dsn->withoutOption(self::NAMESPACE_OPTION)->withoutOption(self::ID_PROPERTY_OPTION));
                $adapter = null === $namespace ? $adapter : $adapter->withNamespace($namespace);

                return null === $idProperty ? $adapter : $adapter->withIdProperty($idProperty);
            }
        }

        throw new \InvalidArgumentException(sprintf('Cannot pick a graph adapter for the DSN scheme "%s"; no graph adapter factory supports it', $dsn->getScheme()));
    }

    /**
     * @throws \InvalidArgumentException
     */
    private static function option(Dsn $dsn, string $option, string $what): ?string
    {
        $value = $dsn->getOption($option);
        if (null !== $value && !is_string($value)) {
            throw new \InvalidArgumentException(sprintf('A graph DSN takes ?%s=<%s>, once', $option, $what));
        }

        return '' === $value ? null : $value;
    }

    public function supports(Dsn $dsn): bool
    {
        foreach ($this->factories as $factory) {
            if ($factory->supports($dsn)) {
                return true;
            }
        }

        return false;
    }
}

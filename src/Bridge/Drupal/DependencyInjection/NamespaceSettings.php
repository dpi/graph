<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\DependencyInjection;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * Represents a single Connection+Namespace combination.
 *
 * The settings the container uses to build services for a namespace of a connection.
 */
final readonly class NamespaceSettings
{
    /**
     * @param string|null $namespace
     *   null for the default namespace of the connection
     * @param list<string> $listeners
     *   the ids of the listeners enabled for the namespace
     *   (EntityGraphListenersPass::LISTENER_CLASSES)
     * @param Bridge\Source\EntitySettings|null $entities
     *   the entity settings of the namespace, or null for the default settings
     * @param array<string, array<mixed>> $sources
     *   the settings of each source for the namespace, by source name, such
     *   as `drupal-menus`, as arrays (SourceSettingsSerializer::normalize()).
     *   A source that is not in the array uses the default settings of the
     *   source.
     */
    public function __construct(
        public string $connection,
        public ?string $namespace,
        public array $listeners = [],
        public ?Bridge\Source\EntitySettings $entities = null,
        public array $sources = [],
    ) {
    }

    /**
     * Gets the key for the connection and namespace, such as `postgres:foo`.
     */
    public function key(): string
    {
        return Bridge\Source\EntityGraphDispatcherLocator::key($this->connection, $this->namespace);
    }
}

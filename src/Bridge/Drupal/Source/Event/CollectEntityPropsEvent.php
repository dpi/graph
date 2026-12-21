<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Props;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Collects the properties of an entity node.
 *
 * The event is dispatched once per entity, when the default revision is added
 * to the load, before CollectRevisionEvent.
 *
 * The base props are set before the event: `type`, `kind`, `entityType`,
 * `bundle`, `entityId` and `present` (DrupalEntityNode::PRESENT). An entity
 * type with revisions or a published flag also has `hasPast`, `hasCurrent`
 * and `hasFuture`. Listeners add the other properties.
 *
 * @phpstan-import-type PropValue from Props\PropsInterface
 * @phpstan-import-type PropsArray from Props\PropsInterface
 */
final class CollectEntityPropsEvent extends Event
{
    /**
     * @var array<string, true>
     *   the keys of the base props, which listeners cannot change
     */
    private readonly array $base;

    /**
     * @param PropsArray $props
     *   the base props
     */
    public function __construct(
        public readonly Bridge\Node\DrupalEntityNode $node,
        private array $props,
    ) {
        $this->base = array_fill_keys(array_keys($props), true);
    }

    /**
     * Sets a property of the entity node.
     *
     * A property set again replaces the earlier value.
     *
     * @param PropValue $value
     *
     * @throws \InvalidArgumentException
     *   when the key is a base prop
     */
    public function set(string $key, mixed $value): void
    {
        if (isset($this->base[$key])) {
            throw new \InvalidArgumentException(sprintf('The entity node prop is set before the event and cannot be changed: %s', $key));
        }
        $this->props[$key] = $value;
    }

    /**
     * Gets the base props, then the props that listeners set.
     *
     * @return PropsArray
     */
    public function props(): array
    {
        return $this->props;
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The event dispatcher that EntityGraphSource dispatches events on.
 *
 * Each event goes to the dispatcher that is current in
 * EntityGraphDispatcherLocator. That is the site dispatcher, or, within in(),
 * the namespace dispatcher.
 */
final readonly class CurrentNamespaceDispatcher implements EventDispatcherInterface
{
    public function __construct(
        private EntityGraphDispatcherLocator $dispatchers,
    ) {
    }

    public function dispatch(object $event, ?string $eventName = null): object
    {
        return $this->dispatchers->current()->dispatch($event, $eventName);
    }
}

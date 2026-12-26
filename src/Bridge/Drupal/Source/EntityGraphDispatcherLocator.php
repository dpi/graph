<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Dpi\Graph\Source;
use Psr\Container\ContainerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A locator containing event dispatchers for EntityGraphSource, one per namespace.
 *
 * There is one dispatcher per namespace of a connection that has separate
 * listeners, by the connection and the namespace (key()). The site dispatcher
 * is used for the other namespaces (default()).
 *
 * A namespace is used as written. Null is the default namespace of the
 * connection, whichever namespace that is. A namespace given by name is a
 * different key from null, even when the name is the namespace the connection
 * uses for null.
 *
 * EntityGraphListenersPass builds the dispatchers, each with the listeners
 * turned on for the dispatcher namespace. The site dispatcher also dispatches
 * what is collected once for the site (CollectFileSystemsEvent).
 *
 * The source dispatches on the current dispatcher (CurrentNamespaceDispatcher).
 * The current dispatcher is the site dispatcher, or, within in(), the namespace
 * dispatcher. Code that loads or syncs into a namespace sets the namespace
 * once, around the work, and the sources in between pass nothing down. The
 * manifests of a source are a generator, and the events are dispatched as the
 * generator is iterated. Iterate the generator within in().
 */
final class EntityGraphDispatcherLocator
{
    /**
     * The dispatcher of the namespace that the work within in() is for.
     *
     * Outside in(), the site dispatcher.
     */
    private EventDispatcherInterface $current;

    /**
     * The key() of the namespace that in() is running work for.
     *
     * Null when in() is not running.
     */
    private ?string $currentKey = null;

    /**
     * @param EventDispatcherInterface $default
     *   the site dispatcher, for a namespace without a separate dispatcher, and
     *   for what is collected once for the site
     * @param ContainerInterface $dispatchers
     *   the dispatchers of the namespaces that have a separate dispatcher, by
     *   key()
     * @param array<string, array<string, array<mixed>>> $sourceSettings
     *   the settings of each source for each namespace, by key() and then by
     *   source name, as arrays (SourceSettingsSerializer::normalize())
     * @param SourceSettingsSerializer|null $serializer
     *   makes the settings of a source from the array. When null, the
     *   serializer of SourceSettingsSerializer::create() is used.
     */
    public function __construct(
        private readonly EventDispatcherInterface $default,
        private readonly ContainerInterface $dispatchers,
        private readonly array $sourceSettings = [],
        private readonly ?SourceSettingsSerializer $serializer = null,
    ) {
        $this->current = $default;
    }

    /**
     * Runs work for a namespace of a connection, with the namespace dispatcher
     * current.
     *
     * The namespace dispatcher is current (get()) while the work runs.
     * Afterwards the previous dispatcher is current again, however the work
     * ends.
     *
     * Within another in(), the inner namespace dispatcher is current until the
     * inner work ends.
     *
     * @template T
     *
     * @param string|null $namespace
     *   null for the default namespace of the connection
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function in(string $connection, ?string $namespace, \Closure $work): mixed
    {
        [$previous, $previousKey] = [$this->current, $this->currentKey];
        $this->current = $this->get($connection, $namespace);
        $this->currentKey = self::key($connection, $namespace);
        try {
            return $work();
        } finally {
            [$this->current, $this->currentKey] = [$previous, $previousKey];
        }
    }

    /**
     * Gets the settings of a source for the namespace that in() is running
     * work for.
     *
     * The settings are an object of the settings class of the source. For
     * example, the settings of MenuGraphSource are MenuSettings.
     *
     * Gets the default settings of the source when in() is not running, or
     * when the namespace has no settings for the source.
     *
     * @template TSettings of SourceSettingsInterface
     *
     * @param class-string<ConfigurableSourceInterface<TSettings>> $source
     *
     * @return TSettings
     */
    public function currentSourceSettings(string $source): SourceSettingsInterface
    {
        return $this->settingsOf($source, $this->currentKey);
    }

    /**
     * Gets the settings of a source for a namespace of a connection.
     *
     * Gets the default settings of the source when the namespace has no
     * settings for the source.
     *
     * @template TSettings of SourceSettingsInterface
     *
     * @param class-string<ConfigurableSourceInterface<TSettings>> $source
     * @param string|null $namespace
     *   null for the default namespace of the connection
     *
     * @return TSettings
     */
    public function sourceSettings(string $source, string $connection, ?string $namespace): SourceSettingsInterface
    {
        return $this->settingsOf($source, self::key($connection, $namespace));
    }

    /**
     * Makes the settings of a source for a namespace key().
     *
     * @template TSettings of SourceSettingsInterface
     *
     * @param class-string<ConfigurableSourceInterface<TSettings>> $source
     * @param string|null $key
     *   null for the default settings of the source
     *
     * @return TSettings
     */
    private function settingsOf(string $source, ?string $key): SourceSettingsInterface
    {
        $settings = null === $key ? [] : $this->sourceSettings[$key][Source\AsGraphSource::nameOf($source)] ?? [];

        return ($this->serializer ?? SourceSettingsSerializer::create())->denormalize($source, $settings);
    }

    /**
     * Gets the dispatcher of the namespace that the work within in() is for.
     *
     * Outside in(), gets the site dispatcher.
     */
    public function current(): EventDispatcherInterface
    {
        return $this->current;
    }

    /**
     * Gets the dispatcher of a namespace of a connection.
     *
     * Gets the namespace dispatcher, or else the site dispatcher.
     *
     * @param string|null $namespace
     *   null for the default namespace of the connection
     */
    public function get(string $connection, ?string $namespace): EventDispatcherInterface
    {
        $key = self::key($connection, $namespace);
        if (!$this->dispatchers->has($key)) {
            return $this->default;
        }
        $dispatcher = $this->dispatchers->get($key);
        \assert($dispatcher instanceof EventDispatcherInterface);

        return $dispatcher;
    }

    /**
     * Checks whether a namespace of a connection has a separate dispatcher,
     * rather than the site dispatcher.
     */
    public function has(string $connection, ?string $namespace): bool
    {
        return $this->dispatchers->has(self::key($connection, $namespace));
    }

    /**
     * Gets the site dispatcher.
     */
    public function default(): EventDispatcherInterface
    {
        return $this->default;
    }

    /**
     * Makes the key of a namespace of a connection.
     *
     * The key is the connection name, then `:` and the namespace when there is
     * one, such as `postgres:foo`. For the default namespace of the connection,
     * the key is the name alone.
     */
    public static function key(string $connection, ?string $namespace): string
    {
        return null === $namespace ? $connection : $connection . ':' . $namespace;
    }
}

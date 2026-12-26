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
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Registers the event dispatchers and listeners of EntityGraphSource.
 *
 * Add the pass before the optimization passes (the default), so autowiring and
 * the event subscriber pass see the definitions.
 *
 * @internal
 */
final class EntityGraphListenersPass implements CompilerPassInterface
{
    /**
     * The service id of the site event dispatcher for EntityGraphSource.
     */
    public const DISPATCHER = 'graph.entity_source.event_dispatcher';

    /**
     * The service id of the locator for namespace dispatchers.
     *
     * The locator contains a dispatcher for each configured namespace, keyed by
     * EntityGraphDispatcherLocator::key().
     */
    public const NAMESPACE_DISPATCHERS = 'graph.entity_source.namespace_event_dispatchers';

    /**
     * The events dispatched once for the site, on the site dispatcher only.
     *
     * For example, CollectFileSystemsEvent is dispatched once to collect the
     * site file systems, outside a load.
     *
     * @var list<class-string>
     */
    public const SITE_EVENTS = [
        Bridge\Source\Event\CollectFileSystemsEvent::class,
    ];

    /**
     * The tag for event listeners.
     *
     * The Symfony RegisterListenersPass collects listeners by this tag. The
     * Drupal event subscriber pass runs RegisterListenersPass.
     */
    public const TAG = 'kernel.event_listener';

    /**
     * The listener classes, keyed by listener id.
     *
     * @var array<string, class-string>
     */
    public const LISTENER_CLASSES = [
        Bridge\Source\EventListener\ReferenceFieldListener::ID => Bridge\Source\EventListener\ReferenceFieldListener::class,
        Bridge\Source\EventListener\OwnerListener::ID => Bridge\Source\EventListener\OwnerListener::class,
        Bridge\Source\EventListener\AuthorshipListener::ID => Bridge\Source\EventListener\AuthorshipListener::class,
        Bridge\Source\EventListener\BundleListener::ID => Bridge\Source\EventListener\BundleListener::class,
        Bridge\Source\EventListener\EntityDisplayConfigListener::ID => Bridge\Source\EventListener\EntityDisplayConfigListener::class,
        Bridge\Source\EventListener\LayoutSectionListener::ID => Bridge\Source\EventListener\LayoutSectionListener::class,
        Bridge\Source\EventListener\LinkedFileListener::ID => Bridge\Source\EventListener\LinkedFileListener::class,
        Bridge\Source\EventListener\MediaEmbedListener::ID => Bridge\Source\EventListener\MediaEmbedListener::class,
        Bridge\Source\EventListener\EntityEmbedListener::ID => Bridge\Source\EventListener\EntityEmbedListener::class,
        Bridge\Source\EventListener\WebformListener::ID => Bridge\Source\EventListener\WebformListener::class,
        Bridge\Source\EventListener\EntityPropsListener::ID => Bridge\Source\EventListener\EntityPropsListener::class,
        Bridge\Source\EventListener\LocalFilesListener::ID => Bridge\Source\EventListener\LocalFilesListener::class,
        Bridge\Source\EventListener\FlysystemFilesListener::ID => Bridge\Source\EventListener\FlysystemFilesListener::class,
        Bridge\Source\EventListener\S3fsFilesListener::ID => Bridge\Source\EventListener\S3fsFilesListener::class,
        Bridge\Source\EventListener\RemoteMediaListener::ID => Bridge\Source\EventListener\RemoteMediaListener::class,
        Bridge\Source\EventListener\VideoEmbedFieldListener::ID => Bridge\Source\EventListener\VideoEmbedFieldListener::class,
        Bridge\Source\EventListener\YoutubeFieldListener::ID => Bridge\Source\EventListener\YoutubeFieldListener::class,
        Bridge\Source\EventListener\IframeFieldListener::ID => Bridge\Source\EventListener\IframeFieldListener::class,
        Bridge\Source\EventListener\UrlEmbedListener::ID => Bridge\Source\EventListener\UrlEmbedListener::class,
        Bridge\Source\EventListener\CkeditorMediaEmbedListener::ID => Bridge\Source\EventListener\CkeditorMediaEmbedListener::class,
        Bridge\Source\EventListener\LinkedRemoteListener::ID => Bridge\Source\EventListener\LinkedRemoteListener::class,
        Bridge\Source\EventListener\CanonicalUrlListener::ID => Bridge\Source\EventListener\CanonicalUrlListener::class,
        Bridge\Source\EventListener\PathAliasListener::ID => Bridge\Source\EventListener\PathAliasListener::class,
        Bridge\Source\EventListener\RedirectListener::ID => Bridge\Source\EventListener\RedirectListener::class,
        Bridge\Source\EventListener\LinkedUrlListener::ID => Bridge\Source\EventListener\LinkedUrlListener::class,
        Bridge\Source\EventListener\LinkFieldListener::ID => Bridge\Source\EventListener\LinkFieldListener::class,
        Bridge\Source\EventListener\FrontPageListener::ID => Bridge\Source\EventListener\FrontPageListener::class,
        Bridge\Source\EventListener\RenderedPageListener::ID => Bridge\Source\EventListener\RenderedPageListener::class,
        Bridge\Source\EventListener\RenderedViewModesListener::ID => Bridge\Source\EventListener\RenderedViewModesListener::class,
        Bridge\Source\EventListener\MissingEntitiesListener::ID => Bridge\Source\EventListener\MissingEntitiesListener::class,
    ];

    /**
     * @param list<NamespaceSettings> $namespaces
     *   the settings for each namespace of a connection, including the
     *   listeners enabled for the namespace
     */
    public function __construct(
        private readonly array $namespaces = [],
    ) {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::DISPATCHER) && !$container->hasAlias(self::DISPATCHER)) {
            $container->setDefinition(
                id: self::DISPATCHER,
                // Public, because the Drupal event subscriber pass runs after unused private services
                // are removed, and finds the dispatcher by id.
                definition: (new Definition(EventDispatcher::class))->setPublic(true),
            );
        }

        // Collect the dispatcher id and the enabled listener ids for each
        // namespace key. When two entries have the same namespace, the
        // namespace enables the listeners of both entries.
        $dispatchers = [];
        $enabled = [];
        $entitySettings = [];
        $sourceSettings = [];
        foreach ($this->namespaces as $namespace) {
            $key = $namespace->key();
            $dispatchers[$key] = self::DISPATCHER . '.' . $key;
            $enabled[$key] = [...$enabled[$key] ?? [], ...$namespace->listeners];
            if (null !== $namespace->entities) {
                $entitySettings[$key] = $namespace->entities;
            }
            // When two entries have the same namespace, the settings of a
            // source come from the last entry that has the source.
            $sourceSettings[$key] = $namespace->sources + ($sourceSettings[$key] ?? []);
            // Public, the same as the site dispatcher.
            $container->setDefinition($dispatchers[$key], (new Definition(EventDispatcher::class))->setPublic(true));
        }

        // Copy the listeners that other modules add to the site dispatcher onto
        // each namespace dispatcher. This runs before the graph listeners are
        // tagged, so the graph listeners are added only to the dispatchers that
        // enable them.
        foreach ($container->findTaggedServiceIds(self::TAG) as $serviceId => $tags) {
            $definition = $container->getDefinition($serviceId);
            foreach ($tags as $tag) {
                if (self::DISPATCHER === ($tag['dispatcher'] ?? null)) {
                    foreach ($dispatchers as $dispatcher) {
                        $definition->addTag(self::TAG, ['dispatcher' => $dispatcher] + $tag);
                    }
                }
            }
        }

        foreach (self::LISTENER_CLASSES as $id => $class) {
            $enabledBy = array_keys(array_filter($enabled, static fn (array $ids): bool => \in_array($id, $ids, true)));
            if ([] === $enabledBy || $container->hasDefinition($class)) {
                continue;
            }
            // Add the listener to the site dispatcher and to each namespace
            // dispatcher that enables the listener. A listener for site events
            // only (SITE_EVENTS) is added to the site dispatcher only.
            $on = [self::DISPATCHER, ...self::perNamespace($id) ? array_map(static fn (string $key): string => $dispatchers[$key], $enabledBy) : []];
            // Public, because the Drupal event subscriber pass runs after
            // unused private services are removed.
            $definition = $container->setDefinition($class, (new Definition($class))->setAutowired(true)->setPublic(true));
            foreach (self::listeners($class) as $listener) {
                foreach ($on as $dispatcher) {
                    $definition->addTag(self::TAG, $listener + ['dispatcher' => $dispatcher]);
                }
            }
        }

        $container->setDefinition(self::NAMESPACE_DISPATCHERS, (new Definition(ServiceLocator::class))
            ->setArguments([array_map(static fn (string $dispatcher): ServiceClosureArgument => new ServiceClosureArgument(new Reference($dispatcher)), $dispatchers)])
            ->addTag('container.service_locator'));
        if (!$container->hasDefinition(Bridge\Source\EntityGraphDispatcherLocator::class)) {
            $container->setDefinition(Bridge\Source\EntityGraphDispatcherLocator::class, (new Definition(Bridge\Source\EntityGraphDispatcherLocator::class))
                ->setArguments([
                    new Reference(self::DISPATCHER),
                    new Reference(self::NAMESPACE_DISPATCHERS),
                    // The container cannot hold objects, so the settings are
                    // stored as a string and rebuilt by the factory.
                    (new Definition(Bridge\Source\EntitySettingsByNamespace::class))
                        ->setFactory([Bridge\Source\EntitySettingsByNamespace::class, 'unserialize'])
                        ->setArguments([Bridge\Source\EntitySettingsByNamespace::of($entitySettings)->serialize()]),
                    $sourceSettings,
                    new Reference(Bridge\Source\SourceSettingsSerializer::class),
                ])
                ->setPublic(true));
        }

        if (!$container->hasDefinition(Bridge\Source\CurrentNamespaceDispatcher::class)) {
            $container->setDefinition(
                Bridge\Source\CurrentNamespaceDispatcher::class,
                new Definition(Bridge\Source\CurrentNamespaceDispatcher::class, [new Reference(Bridge\Source\EntityGraphDispatcherLocator::class)]),
            );
        }
        if ($container->hasDefinition(Bridge\Source\EntityGraphSource::class)) {
            $source = $container->getDefinition(Bridge\Source\EntityGraphSource::class);
            if (!\array_key_exists('$eventDispatcher', $source->getArguments())) {
                $source->setArgument('$eventDispatcher', new Reference(Bridge\Source\CurrentNamespaceDispatcher::class));
            }
            if (!\array_key_exists('$namespaces', $source->getArguments())) {
                $source->setArgument('$namespaces', new Reference(Bridge\Source\EntityGraphDispatcherLocator::class));
            }
        }
        if ($container->hasDefinition(Bridge\Source\MenuGraphSource::class)) {
            $source = $container->getDefinition(Bridge\Source\MenuGraphSource::class);
            if (!\array_key_exists('$namespaces', $source->getArguments())) {
                $source->setArgument('$namespaces', new Reference(Bridge\Source\EntityGraphDispatcherLocator::class));
            }
        }
    }

    /**
     * Checks whether a listener can be added to namespace dispatchers.
     *
     * Returns true when the listener listens to at least one event outside
     * SITE_EVENTS, such as an event dispatched while the source loads.
     */
    public static function perNamespace(string $id): bool
    {
        return [] !== array_diff(array_column(self::listeners(self::LISTENER_CLASSES[$id]), 'event'), self::SITE_EVENTS);
    }

    /**
     * Gets the ids of the listeners enabled for a new namespace.
     *
     * Returns the listeners where #[AsEntityGraphListener] sets
     * enabledByDefault to true, and the listeners without the attribute.
     *
     * @return list<string>
     */
    public static function enabledByDefault(): array
    {
        return array_filter(array_keys(self::LISTENER_CLASSES), static fn (string $id): bool => Bridge\Source\EventListener\AsEntityGraphListener::of(self::LISTENER_CLASSES[$id])->enabledByDefault ?? true)
            |> array_values(...);
    }

    /**
     * Gets the #[AsEventListener] methods of a class, in declaration order.
     *
     * For each method, returns the event, the method name and the listener
     * priority. The event comes from the attribute, or from the type of the
     * first method parameter. The priority is 0 when the attribute has none
     * (Symfony 8 allows a null priority).
     *
     * @param class-string $class
     *
     * @return list<array{event: string, method: string, priority: int}>
     */
    public static function listeners(string $class): array
    {
        $listeners = [];
        foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(AsEventListener::class) as $attribute) {
                $listener = $attribute->newInstance();
                $type = ($method->getParameters()[0] ?? null)?->getType();
                $event = $listener->event ?? ($type instanceof \ReflectionNamedType ? $type->getName() : null);
                if (null === $event) {
                    throw new \LogicException(\sprintf('%s::%s() has no event. Set the event on #[AsEventListener], or add a type to the first parameter.', $class, $method->getName()));
                }
                $listeners[] = ['event' => $event, 'method' => $method->getName(), 'priority' => $listener->priority ?? 0];
            }
        }

        return $listeners;
    }
}

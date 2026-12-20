<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

/**
 * The entity settings of each namespace of a connection.
 *
 * The settings are keyed by EntityGraphDispatcherLocator::key(). The container
 * stores the settings as a string (serialize()), and the factory of the
 * service rebuilds them (unserialize()).
 */
final readonly class EntitySettingsByNamespace
{
    /**
     * @param array<string, EntitySettings> $settings
     */
    private function __construct(
        private array $settings,
    ) {
    }

    /**
     * Makes the settings from the entity settings of each namespace.
     *
     * @param iterable<string, EntitySettings> $settings
     *   the entity settings, by EntityGraphDispatcherLocator::key()
     */
    public static function of(iterable $settings = []): self
    {
        return new self(settings: iterator_to_array($settings));
    }

    /**
     * Makes the settings from the string of serialize().
     */
    public static function unserialize(string $serialized): self
    {
        $settings = json_decode($serialized, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($settings)) {
            throw new \InvalidArgumentException('The serialized entity settings are not an object.');
        }

        $byKey = [];
        foreach ($settings as $key => $value) {
            $byKey[(string) $key] = EntitySettings::fromArray(\is_array($value) ? $value : []);
        }

        return new self(settings: $byKey);
    }

    /**
     * Gets the settings as a string, to store in the container.
     */
    public function serialize(): string
    {
        $settings = array_map(static fn (EntitySettings $settings): array => $settings->toArray(), $this->settings);

        return json_encode((object) $settings, \JSON_THROW_ON_ERROR);
    }

    /**
     * Gets the entity settings of a namespace.
     *
     * Gets the default settings when the namespace has no settings.
     */
    public function get(string $key): EntitySettings
    {
        return $this->settings[$key] ?? EntitySettings::of();
    }
}

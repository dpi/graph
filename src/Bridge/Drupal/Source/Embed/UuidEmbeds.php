<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Embed;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * Collects entities embedded by uuid (UuidEmbed).
 *
 * The embeds are collected until the entity ids are looked up. Per entity type,
 * the collection gives the uuids to look up, then the edges to the entities
 * found.
 *
 * @internal
 */
final class UuidEmbeds
{
    /**
     * @var list<UuidEmbed>
     */
    private array $embeds = [];

    public function add(UuidEmbed $embed): void
    {
        $this->embeds[] = $embed;
    }

    /**
     * @return list<string>
     *   the entity types embedded, each once
     */
    public function entityTypeIds(): array
    {
        return array_map(static fn (UuidEmbed $embed): string => $embed->entityType, $this->embeds)
            |> array_unique(...)
            |> array_values(...);
    }

    /**
     * @return list<string>
     *   the embedded uuids of an entity type, each once
     */
    public function uuids(string $entityTypeId): array
    {
        return array_map(static fn (UuidEmbed $embed): string => $embed->uuid, $this->of($entityTypeId))
            |> array_unique(...)
            |> array_values(...);
    }

    /**
     * Makes the edges of the embeds of an entity type whose uuids have an id.
     *
     * An embed of a uuid without an id has no edge.
     *
     * @param array<string, int|string> $ids
     *   uuid => id
     *
     * @return \Generator<Bridge\Source\Edge\DrupalEntityReferenceEdge>
     */
    public function edges(string $entityTypeId, array $ids): \Generator
    {
        foreach ($this->of($entityTypeId) as $embed) {
            if (isset($ids[$embed->uuid])) {
                yield $embed->edge($ids[$embed->uuid]);
            }
        }
    }

    /**
     * @return list<UuidEmbed>
     */
    private function of(string $entityTypeId): array
    {
        return array_filter($this->embeds, static fn (UuidEmbed $embed): bool => $embed->entityType === $entityTypeId)
            |> array_values(...);
    }
}

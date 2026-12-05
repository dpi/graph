<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Id;

/**
 * A saved path id.
 *
 * Compare path ids with `===`.
 * Use IdMap (or Paths) for maps, and IdSet for sets.
 *
 * A path id is not a node id: a saved path and a node can use the same id
 * string.
 */
final class PathId implements \Stringable, \JsonSerializable
{
    /**
     * @internal PathIdRepository creates path ids
     */
    private function __construct(
        public readonly string $value,
    ) {
    }

    /**
     * Returns the PathId for an id string.
     *
     * - An int becomes a string.
     * - When $id is a PathId, it is returned directly without checking PathIdRepository.
     */
    public static function of(self|string|int $id): self
    {
        return $id instanceof self ? $id : PathIdRepository::get((string) $id);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __destruct()
    {
        PathIdRepository::forget($this);
    }

    private function __clone()
    {
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException(sprintf('A PathId is not serialized, as a copy would be a second object for "%s": serialize its value', $this->value));
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A PathId is not unserialized: PathId::of() its value');
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\GraphAdapterInterface;

/**
 * Implements the id property methods of GraphAdapterInterface. The id property
 * is StorageIds::DEFAULT_PROPERTY until withIdProperty() sets another property.
 * Also provides the StorageIds for the id property.
 *
 * @phpstan-require-implements Adapter\GraphAdapterInterface
 */
trait IdPropertyTrait
{
    private ?StorageIds $storageIds = null;

    final public function idProperty(): string
    {
        return $this->storageIds()->property;
    }

    /**
     * Returns a copy of the adapter with the new id property.
     */
    #[\NoDiscard]
    public function withIdProperty(?string $property): static
    {
        return clone($this, ['storageIds' => new StorageIds($property ?? StorageIds::DEFAULT_PROPERTY)]);
    }

    final protected function storageIds(): StorageIds
    {
        return $this->storageIds ??= new StorageIds();
    }

    /**
     * Copies the id property to another adapter instance, such as the instance
     * from withNamespace().
     *
     * @template T of self
     *
     * @param T $adapter
     *
     * @return T
     */
    final protected function keepIdProperty(self $adapter): self
    {
        $adapter->storageIds = $this->storageIds;

        return $adapter;
    }
}

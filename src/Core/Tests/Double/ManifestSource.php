<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Double;

use Dpi\Graph\Sync;

/**
 * A source that uses FromManifests and counts how often its manifests are read.
 */
final class ManifestSource implements Sync\ManifestSourceInterface
{
    use Sync\FromManifests {
        propsMerge as private defaultPropsMerge;
    }

    /**
     * How often manifests() ran.
     */
    public int $reads = 0;

    /**
     * @param list<Sync\Manifest> $list
     * @param Sync\PropsMergeInterface|null $merge
     *   the merge, or null for the FromManifests default
     */
    public function __construct(
        private readonly array $list,
        private readonly ?Sync\PropsMergeInterface $merge = null,
    ) {
    }

    public function manifests(): iterable
    {
        $this->reads++;

        yield from $this->list;
    }

    public function propsMerge(): Sync\PropsMergeInterface
    {
        return $this->merge ?? $this->defaultPropsMerge();
    }

    public function nodeCount(): int
    {
        return 0;
    }
}

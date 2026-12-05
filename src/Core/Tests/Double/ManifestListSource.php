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
 * A source whose manifests are a list a test gives.
 */
final class ManifestListSource implements Sync\ManifestSourceInterface
{
    use Sync\FromManifests;

    /**
     * @param list<Sync\Manifest> $list
     */
    public function __construct(
        private readonly array $list,
    ) {
    }

    public function manifests(): iterable
    {
        return $this->list;
    }

    public function nodeCount(): int
    {
        return count($this->list);
    }
}

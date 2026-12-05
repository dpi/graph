<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Remote;

/**
 * A resource on another site: the provider (`youtube`, `vimeo`, or `web` for
 * any other page), the resource id at the provider (such as a video id), and
 * the canonical URL.
 *
 * Every URL form of the resource gives the same canonical URL.
 */
final readonly class RemoteResource
{
    /**
     * @param non-empty-string $provider
     * @param non-empty-string $id
     *   the resource id at the provider; never contains `/`, because the id is
     *   used in a node id and a path
     */
    public function __construct(
        public string $provider,
        public string $id,
        public string $url,
    ) {
    }
}

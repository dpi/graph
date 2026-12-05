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
 * Recognises the URLs of one site, such as YouTube.
 *
 * One resource, such as a video, can have many URLs: short links, mobile
 * hosts, extra query parameters. A provider maps each of them to the same
 * resource, with one canonical URL.
 */
interface RemoteProviderInterface
{
    /**
     * The resource at $url, or null when the URL is not for this provider.
     *
     * Null is how a provider says the URL isn't one of its own (for example,
     * a channel, a profile, or another site), so there is no separate check
     * before calling this.
     */
    public function resource(RemoteUrl $url): ?RemoteResource;
}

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
 * Recognises any web page that no other provider, such as YouTube, recognises.
 *
 * The URL is converted to one standard form: https, lower-case host (`www.`
 * kept, as `www.example.com` and `example.com` can be different sites), no
 * default port, no fragment, no trailing slash, and no tracking parameters
 * (`utm_*`, `fbclid`, `gclid`...).
 *
 * The other parameters are sorted by key, and kept unchanged.
 *
 * The resource id is a hash of the standard URL (the first 128 bits of SHA-256,
 * as hex), because a URL can be long. The hash does not hide the URL.
 */
final class Web implements RemoteProviderInterface
{
    public const PROVIDER = 'web';

    /**
     * Query parameters that track how a link was shared or clicked.
     *
     * The parameters do not change the target.
     */
    private const TRACKING = ['fbclid', 'gclid', 'dclid', 'gbraid', 'wbraid', 'msclkid', 'mc_cid', 'mc_eid', 'igshid', 'yclid', '_ga', '_gl'];

    public function resource(RemoteUrl $url): RemoteResource
    {
        $query = array_filter($url->query, static fn (array $pair): bool => !str_starts_with($pair[0], 'utm_') && !in_array($pair[0], self::TRACKING, true))
            |> array_values(...);
        usort($query, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        $path = implode('/', array_map(rawurlencode(...), $url->segments));
        $canonical = 'https://' . $url->host . (null === $url->port ? '' : ':' . $url->port) . '/' . $path
            . ([] === $query ? '' : '?' . implode('&', array_column($query, 1)));

        return new RemoteResource(self::PROVIDER, substr(hash('sha256', $canonical), 0, 32), $canonical);
    }
}

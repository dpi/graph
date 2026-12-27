<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Remote;

use ClearUrls;

/**
 * Recognises any web page that no other provider, such as YouTube, recognises.
 *
 * The URL is converted to one standard form: https, lower-case host (`www.`
 * kept, as `www.example.com` and `example.com` can be different sites), no
 * default port, no fragment and no trailing slash.
 *
 * The tracking parameters are removed when a ClearURLs cleaner is given. The
 * tracking parameters are the query parameters that the cleaner removes from
 * the URL. Some rules apply to every site (`utm_*`, `fbclid`, `gclid`...).
 * Other rules apply to one site, such as `igshid` on Instagram. Every
 * parameter is kept when no cleaner is given.
 *
 * The other parameters are sorted by key, and kept unchanged.
 *
 * The resource id is a hash of the standard URL (the first 128 bits of SHA-256,
 * as hex), because a URL can be long. The hash does not hide the URL.
 */
final readonly class Web implements RemoteProviderInterface
{
    public const PROVIDER = 'web';

    /**
     * Tracking parameters of every site that the ClearURLs rules do not have.
     */
    private const TRACKING = [
        'gbraid',
        'wbraid',
    ];

    /**
     * A parameter that the ClearURLs rules for every site remove.
     *
     * The parameter is added to the URL that is cleaned. A site that the
     * rules for every site except keeps the parameter, and then keeps the
     * parameters of TRACKING too.
     */
    private const EVERY_SITE = 'utm_source';

    /**
     * @param ClearUrls\ClearUrls|null $clearUrls
     *   the cleaner that decides which query parameters are tracking
     *   parameters. Null keeps every parameter.
     */
    public function __construct(
        private ?ClearUrls\ClearUrls $clearUrls = null,
    ) {
    }

    public function resource(RemoteUrl $url): RemoteResource
    {
        $path = implode('/', array_map(rawurlencode(...), $url->segments));
        $canonical = 'https://' . $url->host . (null === $url->port ? '' : ':' . $url->port) . '/' . $path;
        $query = [] === $url->query || null === $this->clearUrls ? $url->query : self::withoutTracking($this->clearUrls, $canonical, $url->query);
        usort($query, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        if ([] !== $query) {
            $canonical .= '?' . implode('&', array_column($query, 1));
        }

        return new RemoteResource(self::PROVIDER, substr(hash('sha256', $canonical), 0, 32), $canonical);
    }

    /**
     * Removes the tracking parameters from the query pairs of a page.
     *
     * The cleaner rewrites the values of a query, so only the names of the
     * parameters are read from the cleaned URL. Each pair that is kept has
     * the text as written.
     *
     * A URL that the cleaner replaces with the target of a redirect keeps
     * every parameter.
     *
     * @param string $page
     *   the standard URL of the page, without the query
     * @param non-empty-list<array{0: string, 1: string}> $query
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function withoutTracking(ClearUrls\ClearUrls $clearUrls, string $page, array $query): array
    {
        $cleaned = $clearUrls->clean($page . '?' . implode('&', array_column($query, 1)) . '&' . self::EVERY_SITE . '=1');
        if ($cleaned->wasRedirected) {
            return $query;
        }
        $kept = self::names(explode('?', $cleaned->url, 2)[1] ?? '');
        $everySite = !in_array(self::EVERY_SITE, $kept, true);
        // The ClearURLs rule for `utm_` keys matches letters only, so a key with
        // a digit, such as `utm_source2`, is matched by the prefix.
        $extra = static fn (string $key): bool => $everySite && (str_starts_with($key, 'utm_') || in_array($key, self::TRACKING, true));

        return array_filter($query, static fn (array $pair): bool => !$extra($pair[0]) && [] === array_diff(self::names($pair[1]), $kept))
            |> array_values(...);
    }

    /**
     * The names of the parameters of a query, as the cleaner reads the names.
     *
     * For example, `a[]=1&b.c=2` has the names `a` and `b_c`.
     *
     * @return list<string>
     */
    private static function names(string $query): array
    {
        parse_str($query, $params);

        return array_map(strval(...), array_keys($params));
    }
}

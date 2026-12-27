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
 * default port, no fragment, no trailing slash, and no tracking parameters.
 *
 * The tracking parameters are the query parameters that the ClearURLs rules
 * remove from the URL. Some rules apply to every site (`utm_*`, `fbclid`,
 * `gclid`...). Other rules apply to one site, such as `igshid` on Instagram.
 * A site that the rules except keeps every parameter. Referral parameters,
 * such as `ref`, are kept, because a site can use the name for something else.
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
     * The name of the ClearURLs rules that apply to every site.
     *
     * A site that these rules except keeps the parameters of TRACKING too.
     */
    private const EVERY_SITE = 'globalRules';

    /**
     * Tracking parameters of every site that the ClearURLs rules do not have.
     */
    private const TRACKING = [
        'gbraid',
        'wbraid',
    ];

    /**
     * The ClearURLs rules, loaded for the first URL that has a query.
     *
     * @var list<ClearUrls\Provider>|null
     */
    private ?array $rules = null;

    public function resource(RemoteUrl $url): RemoteResource
    {
        $path = implode('/', array_map(rawurlencode(...), $url->segments));
        $canonical = 'https://' . $url->host . (null === $url->port ? '' : ':' . $url->port) . '/' . $path;
        $query = [] === $url->query ? [] : $this->withoutTracking($canonical, $url->query);
        usort($query, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        if ([] !== $query) {
            $canonical .= '?' . implode('&', array_column($query, 1));
        }

        return new RemoteResource(self::PROVIDER, substr(hash('sha256', $canonical), 0, 32), $canonical);
    }

    /**
     * Removes the tracking parameters from the query pairs of a page.
     *
     * The rules of a site match the whole URL, so the page is matched with
     * the query as written.
     *
     * @param string $page
     *   the standard URL of the page, without the query
     * @param non-empty-list<array{0: string, 1: string}> $query
     *
     * @return list<array{0: string, 1: string}>
     */
    private function withoutTracking(string $page, array $query): array
    {
        $url = $page . '?' . implode('&', array_column($query, 1));
        $patterns = [];
        $everySite = false;
        foreach ($this->rules ??= array_values(ClearUrls\Rules::getProviders()) as $site) {
            if ($site->matchesUrl($url)) {
                $patterns = [...$patterns, ...array_values($site->rules)];
                $everySite = $everySite || self::EVERY_SITE === $site->name;
            }
        }
        // The ClearURLs rule for `utm_` keys matches letters only, so a key with
        // a digit, such as `utm_source2`, is matched by the prefix.
        $extra = static fn (string $key): bool => $everySite && (str_starts_with($key, 'utm_') || in_array($key, self::TRACKING, true));

        return array_filter($query, static fn (array $pair): bool => !$extra($pair[0]) && !array_any($patterns, static fn (string $pattern): bool => 1 === preg_match($pattern, $pair[0])))
            |> array_values(...);
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Remote;

use Uri\WhatWg\Url;

/**
 * An http or https URL split into parts, like a browser parses a URL (the
 * WHATWG URL Standard), for a provider (RemoteProviderInterface).
 *
 * The parts are the host (lower case, without a leading `www.`), the path
 * segments, and the query pairs, in order. The fragment is removed. A URL
 * without a scheme (`//youtu.be/…`, common in `<iframe src>`) is treated as
 * https.
 */
final readonly class RemoteUrl
{
    /**
     * @param list<string> $segments
     *   the decoded path segments, without empty segments
     * @param list<array{0: string, 1: string}> $query
     *   the query pairs: each pair has the decoded key, and the original pair
     *   text, with URL Standard percent-encoding (a space becomes `%20`)
     * @param int|null $port
     *   a port other than 80 and 443
     */
    private function __construct(
        public string $host,
        public array $segments,
        public array $query,
        public ?int $port,
    ) {
    }

    /**
     * Splits $url into parts.
     *
     * Returns null when $url is not an http or https URL with a host.
     */
    public static function parse(string $url): ?self
    {
        $url = trim($url);
        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        }
        $parsed = Url::parse($url);
        if (null === $parsed || !in_array($parsed->getScheme(), ['http', 'https'], true)) {
            return null;
        }
        $host = rtrim($parsed->getUnicodeHost() ?? '', '.');
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        if ('' === $host) {
            return null;
        }
        $segments = explode('/', $parsed->getPath())
            |> (static fn (array $segments): array => array_map(rawurldecode(...), $segments))
            |> (static fn (array $segments): array => array_filter($segments, static fn (string $segment): bool => '' !== $segment))
            |> array_values(...);
        $query = [];
        foreach (explode('&', $parsed->getQuery() ?? '') as $pair) {
            if ('' !== $pair) {
                $query[] = [urldecode(explode('=', $pair, 2)[0]), $pair];
            }
        }
        $port = $parsed->getPort();

        return new self(
            host: $host,
            segments: $segments,
            query: $query,
            port: in_array($port, [null, 80, 443], true) ? null : $port,
        );
    }

    /**
     * The first decoded value of the query parameter $key.
     *
     * Null when the parameter is missing.
     */
    public function param(string $key): ?string
    {
        foreach ($this->query as [$name, $pair]) {
            if ($name === $key) {
                return urldecode(explode('=', $pair, 2)[1] ?? '');
            }
        }

        return null;
    }

    /**
     * Whether the URL host is one of $hosts.
     *
     * A subdomain of a listed host does not count.
     *
     * @param list<string> $hosts
     */
    public function isHost(array $hosts): bool
    {
        return in_array($this->host, $hosts, true);
    }
}

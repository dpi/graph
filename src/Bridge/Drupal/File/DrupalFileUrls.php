<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\File;

use Dpi\Graph\Source;
use Drupal\Core\Routing\RequestContext;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Uri\WhatWg\Url;

/**
 * Finds the file in a site file system that a URL points to.
 *
 * HtmlUrls reads these URLs from the HTML of a text field.
 *
 * Drupal serves the files of each scheme under a URL prefix:
 * `/sites/default/files/` for public, `/system/files/` for private. A URL
 * points to a file when the URL starts with a prefix. The URL may be a path
 * (`/sites/default/files/2026/hero.jpg`, as CKEditor writes the URL). The URL
 * may be absolute on the site host, with `http` or `https`
 * (`https://example.com/sites/…`). The URL query and fragment are dropped and
 * the path is decoded. A stream uri (`public://2026/hero.jpg`) points to the
 * file as written. Any other URL points to no file: another host, another
 * protocol, a relative path, or a path outside the prefixes.
 *
 * URLs are read as a browser reads them (the WHATWG URL standard). So `\` is
 * read as `/`, leading control characters are dropped, a default port is
 * dropped, and `.` and `..` segments are resolved, also when encoded (`%2e`).
 *
 * The site host is the host that Drupal makes URLs with. On the command line,
 * the host comes from `--uri`. An absolute link to the live site is only
 * recognised when `--uri` is the live site host.
 *
 * A stream wrapper may serve the files from another host, such as an S3 bucket
 * (`https://bucket.s3.amazonaws.com/2026/hero.jpg`) or a CDN domain. A URL of
 * such a scheme points to a file only when the URL has that host. A path
 * without a host is on the site host, so a path never points to such a file.
 */
final class DrupalFileUrls
{
    /**
     * A path that no file is likely to have.
     *
     * The URL of this path, without the path, is the prefix of the scheme URLs.
     */
    private const MARKER = 'dpi-graph-url-prefix';

    /**
     * The host for reading a path without a host, such as `/sites/…`.
     *
     * The `.invalid` domain is reserved, so no site has this host.
     */
    private const PATH_HOST = 'dpi-graph.invalid';

    /**
     * The URL schemes of links to the site.
     *
     * @var list<string>
     */
    private const URL_SCHEMES = [
        'http',
        'https',
    ];

    /**
     * @var array<string, array{host: string|null, path: string, onSite: bool}>|null
     *   keyed by scheme, the longest path first. `onSite` is whether a path
     *   without a host can point to a file of the scheme.
     */
    private ?array $prefixes = null;

    /**
     * @param \Closure(): array<string, string> $urls
     *   scheme => the URL of the scheme files. Called when first needed.
     * @param \Closure(): (string|null) $site
     *   the base URL of the site, or null to read a path without a host as on
     *   the host of every scheme. Called when first needed.
     */
    private function __construct(
        private readonly \Closure $urls,
        private readonly \Closure $site,
    ) {
    }

    /**
     * Gets the URLs of the files in each file system, as Drupal makes the URLs.
     *
     * The URLs are made when a URL is first looked up. Making a URL needs the
     * request (or `--uri`), and a service factory may run before the request.
     */
    public static function create(StreamWrapperManagerInterface $streamWrappers, Source\FileSystem\FileSystems $fileSystems, RequestContext $requestContext): self
    {
        return new self(
            urls: static function () use ($streamWrappers, $fileSystems): array {
                $urls = [];
                foreach ($fileSystems as $scheme => $_) {
                    $wrapper = $streamWrappers->getViaScheme($scheme);
                    if (false === $wrapper) {
                        continue;
                    }
                    // Make the URL of a made-up file. The URL without the file path is the prefix.
                    $wrapper->setUri($scheme . '://' . self::MARKER);
                    $url = $wrapper->getExternalUrl();
                    // Skip the scheme when the stream wrapper changes the path, e.g. adds a query or a token.
                    if (str_ends_with($url, self::MARKER)) {
                        $urls[$scheme] = substr($url, 0, -strlen(self::MARKER));
                    }
                }

                return $urls;
            },
            // Null when no request has set the base URL.
            site: static fn (): ?string => $requestContext->getCompleteBaseUrl() ?: null,
        );
    }

    /**
     * @param array<string, string> $urls
     *   scheme => the URL of the scheme files
     *   (`https://example.com/sites/default/files/`)
     * @param string|null $site
     *   the base URL of the site (`https://example.com`), or null to read a
     *   path without a host as on the host of every scheme
     */
    public static function fromUrls(array $urls, ?string $site = null): self
    {
        return new self(
            urls: static fn (): array => $urls,
            site: static fn (): ?string => $site,
        );
    }

    /**
     * Gets the uri of the file a URL points to.
     *
     * Returns null when the URL points to no file. The class docblock lists the
     * URLs that point to files.
     */
    public function uri(string $url): ?Source\FileSystem\FileUri
    {
        $this->prefixes ??= self::prefixes(($this->urls)(), ($this->site)());

        if (1 === preg_match('#^([a-z][a-z0-9+.-]*)://#i', $url, $match) && isset($this->prefixes[strtolower($match[1])])) {
            $path = substr($url, strlen($match[0]));

            return self::fileUri(strtolower($match[1]), explode('?', explode('#', $path, 2)[0], 2)[0]);
        }

        $parsed = self::parse($url);
        if (null === $parsed || !\in_array($parsed->getScheme(), self::URL_SCHEMES, true)) {
            return null;
        }
        $host = self::host($parsed);
        $path = $parsed->getPath();
        foreach ($this->prefixes as $scheme => $prefix) {
            if ((null === $host ? $prefix['onSite'] : $host === $prefix['host']) && str_starts_with($path, $prefix['path'])) {
                return self::fileUri($scheme, rawurldecode(substr($path, strlen($prefix['path']))));
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $urls
     *
     * @return array<string, array{host: string|null, path: string, onSite: bool}>
     */
    private static function prefixes(array $urls, ?string $site): array
    {
        $site = null === $site ? null : self::parse($site);
        $siteHost = null === $site ? null : self::host($site);
        $prefixes = [];
        foreach ($urls as $scheme => $url) {
            $parsed = self::parse($url);
            if (null !== $parsed) {
                $host = self::host($parsed);
                $prefixes[$scheme] = [
                    'host' => $host,
                    'path' => rtrim($parsed->getPath(), '/') . '/',
                    'onSite' => null === $site || null === $host || $host === $siteHost,
                ];
            }
        }
        uasort($prefixes, static fn (array $a, array $b): int => strlen($b['path']) <=> strlen($a['path']));

        return $prefixes;
    }

    /**
     * Parses a URL as a browser does.
     *
     * A path from the site root (`/sites/…`) is read on PATH_HOST. Returns null
     * for a relative path, a query or fragment alone, and a URL that is not
     * valid.
     */
    private static function parse(string $url): ?Url
    {
        $parsed = Url::parse($url);
        // A browser drops leading control characters and spaces, and reads `\` as `/`.
        if (null === $parsed && \in_array(ltrim($url, "\x00..\x20")[0] ?? '', ['/', '\\'], true)) {
            $parsed = Url::parse($url, new Url('https://' . self::PATH_HOST . '/'));
        }

        return $parsed;
    }

    /**
     * Gets the host and port of a URL, such as `example.com:8080`.
     *
     * Returns null for a path without a host.
     */
    private static function host(Url $url): ?string
    {
        $host = $url->getAsciiHost();
        if (null === $host || self::PATH_HOST === $host) {
            return null;
        }
        $port = $url->getPort();

        return null === $port ? $host : $host . ':' . $port;
    }

    private static function fileUri(string $scheme, string $path): ?Source\FileSystem\FileUri
    {
        try {
            return new Source\FileSystem\FileUri($scheme, $path);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}

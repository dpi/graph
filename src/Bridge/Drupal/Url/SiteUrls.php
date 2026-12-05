<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Url;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RequestContext;

use function Safe\preg_replace;

use Uri\WhatWg\Url;

/**
 * The registry of the base URLs of the site, and the page URLs on each base.
 *
 * The base URLs are the URLs the site is reached at, such as
 * `https://example.com/`, `http://localhost/` or `http://localhost/foo/`. There
 * is one SiteUrl per page and base URL, so one node per base URL. The base URL
 * that Drupal makes URLs with comes first, then the configured base URLs.
 *
 * A base URL may have a path, such as a site in a subdirectory. Page paths are
 * added after the base URL path, so `/node/12` on `http://localhost/foo/` is
 * `http://localhost/foo/node/12`. A link is a page of a base URL only when the
 * link path starts with the base URL path, so `http://localhost/node/12` is not
 * a page of `http://localhost/foo/`.
 *
 * A link is parsed as a browser parses the link (the WHATWG URL Standard).
 * Every path is written as the site writes what Drupal resolves the path to
 * (InboundPaths).
 */
final class SiteUrls
{
    /**
     * @var list<array{url: string, origin: string, path: string}>|null
     *   in the order of the base URLs
     */
    private ?array $bases = null;

    /**
     * @var array<string, string>|null
     *   langcode => the language path prefix, when languages are negotiated by
     *   path prefix
     */
    private ?array $prefixes = null;

    /**
     * @param \Closure(): list<string> $baseUrls
     *   the base URLs, called when first needed
     * @param \Closure(): array<string, string> $prefixUrls
     *   langcode => the language path prefix, called when first needed
     * @param (\Closure(string, string): string)|null $resolve
     *   a path in a language => the path as the site writes the path
     *   (InboundPaths::resolve()). Null to keep paths as written.
     * @param (\Closure(string, string): ?UrlType)|null $urlType
     *   a path in a language => the type of the path (InboundPaths::urlType()).
     *   Null for URLs with no type.
     */
    private function __construct(
        private readonly \Closure $baseUrls,
        private readonly \Closure $prefixUrls,
        private readonly ?\Closure $resolve = null,
        private readonly ?\Closure $urlType = null,
    ) {
    }

    /**
     * Makes the registry from the Drupal settings.
     *
     * The base URLs are the base URL that Drupal makes URLs with, then the
     * configured base URLs. The language prefixes come from language
     * negotiation by URL prefix (`language.negotiation`). There are no prefixes
     * without the Language module.
     *
     * The base URLs and prefixes are read when first needed, since the request
     * (or `--uri`) may not exist when the service is made.
     *
     * @param \Closure(): list<string> $configured
     *   the configured base URLs
     */
    public static function create(RequestContext $context, ConfigFactoryInterface $configFactory, \Closure $configured, ?InboundPaths $inbound = null): self
    {
        return new self(
            baseUrls: static fn (): array => [$context->getCompleteBaseUrl() . '/', ...$configured()],
            prefixUrls: static function () use ($configFactory): array {
                $config = $configFactory->get('language.negotiation');
                $prefixes = $config->get('url.prefixes');
                if ('path_prefix' !== ($config->get('url.source') ?? 'path_prefix') || !is_array($prefixes)) {
                    return [];
                }

                $byLangcode = [];
                foreach ($prefixes as $langcode => $prefix) {
                    $byLangcode[(string) $langcode] = is_string($prefix) ? trim($prefix, '/') : '';
                }

                return $byLangcode;
            },
            resolve: null === $inbound ? null : $inbound->resolve(...),
            urlType: null === $inbound ? null : $inbound->urlType(...),
        );
    }

    /**
     * @param list<string> $bases
     *   the base URLs. Root-relative links, such as `/foo/node/12`, are resolved
     *   on the origin of the first base URL.
     * @param array<string, string> $prefixes
     *   langcode => the language path prefix ('' for none)
     * @param (\Closure(string, string): string)|null $resolve
     *   a path in a language => the path as the site writes the path. Null to
     *   keep paths as written.
     */
    public static function fromUrls(array $bases, array $prefixes = [], ?\Closure $resolve = null): self
    {
        return new self(
            baseUrls: static fn (): array => $bases,
            prefixUrls: static fn (): array => $prefixes,
            resolve: $resolve,
        );
    }

    /**
     * Forgets the base URLs and language prefixes, so both are read again when
     * next needed.
     *
     * Call this after the settings change.
     */
    public function reset(): void
    {
        $this->bases = null;
        $this->prefixes = null;
    }

    /**
     * @return list<string>
     *   the base URLs, each once, with a trailing slash, such as
     *   `http://localhost/foo/`. The class docblock describes the order.
     */
    public function bases(): array
    {
        return array_column($this->resolvedBases(), 'url');
    }

    /**
     * Gets the URL of a page on every base URL.
     *
     * For a language, the URL has the language prefix. For no language (null,
     * `und`, `zxx`, EdgeSet::LANGCODE_ALL), there is one URL per language
     * prefix, since such a page is at every prefix. Without prefixes, there is
     * one URL per base URL.
     *
     * @param string $path
     *   the page path, such as `/node/12`, an alias or a redirect source
     *
     * @return list<SiteUrl>
     *   each with the URL language, or EdgeSet::LANGCODE_ALL when there are no
     *   prefixes
     */
    public function urls(string $path, ?string $langcode = null): array
    {
        $prefixes = $this->resolvedPrefixes();
        $langcodes = match (true) {
            [] === $prefixes => [Bridge\Source\Edge\EdgeSet::LANGCODE_ALL],
            null === $langcode, in_array($langcode, ['und', 'zxx', Bridge\Source\Edge\EdgeSet::LANGCODE_ALL], true) => array_map('strval', array_keys($prefixes)),
            default => [$langcode],
        };

        $urls = [];
        foreach ($this->bases() as $base) {
            foreach ($langcodes as $code) {
                $urls[] = $this->on($base, $code, $path);
            }
        }

        return $urls;
    }

    /**
     * Gets the URL of a page on the first base URL, as in urls().
     *
     * The first base URL is the base URL that the site makes links on. A link
     * to a path leads to this URL, as Drupal renders the link.
     *
     * @return list<SiteUrl>
     */
    public function first(string $path, ?string $langcode = null): array
    {
        $first = $this->bases()[0] ?? null;

        return array_filter($this->urls($path, $langcode), static fn (SiteUrl $url): bool => $url->base === $first)
            |> array_values(...);
    }

    /**
     * Gets the URL of a page on one base URL, in one language.
     *
     * A page on that base URL, in that language, leads to this URL.
     */
    public function on(string $base, string $langcode, string $path): SiteUrl
    {
        $urlType = null === $this->urlType ? null : ($this->urlType)(self::path($path), $langcode);
        if (null !== $this->resolve) {
            $path = ($this->resolve)(self::path($path), $langcode);
        }
        $prefix = $this->resolvedPrefixes()[$langcode] ?? '';
        $path = self::path(('' === $prefix ? '' : '/' . $prefix) . '/' . ltrim($path, '/'));

        return new SiteUrl($base, $langcode, $base . ltrim($path, '/'), $urlType);
    }

    /**
     * Parses an internal link to a page of the site, on the link base URL.
     *
     * Returns null when the link is not to a page of the site. The class
     * docblock describes how links are parsed.
     */
    public function parse(string $link): ?SiteUrl
    {
        $link = trim($link);
        $bases = $this->resolvedBases();
        // a relative path, or a query or a fragment alone, is not a page of the
        // site
        if ([] === $bases || 1 !== preg_match('#^([a-z][a-z0-9+.-]*:|[/\\\\])#i', $link)) {
            return null;
        }

        foreach ($bases as $base) {
            // resolve the link as a browser on the base URL does. Root relative
            // is on the first base URL. Protocol relative uses the scheme of
            // the base URL.
            $parsed = Url::parse($link, Url::parse(1 === preg_match('#^[/\\\\]{2}#', $link) ? $base['origin'] : $bases[0]['origin']));
            if (null === $parsed || !in_array($parsed->getScheme(), ['http', 'https'], true) || null === $parsed->getAsciiHost()) {
                continue;
            }
            $path = self::path(rawurldecode($parsed->getPath()));
            if (self::origin($parsed->getScheme(), $parsed->getAsciiHost(), $parsed->getPort()) !== $base['origin']) {
                continue;
            }
            if ($path . '/' === $base['path'] || str_starts_with($path, $base['path'])) {
                [$within, $urlType] = $this->resolveWithin(substr($path, strlen($base['path'])));

                return new SiteUrl($base['url'], Bridge\Source\Edge\EdgeSet::LANGCODE_ALL, $base['url'] . ltrim($within, '/'), $urlType);
            }
        }

        return null;
    }

    /**
     * Splits a path within a base URL into the language and the path.
     *
     * The path may start with a language prefix. The rest of the path is
     * written as the site writes the path (as in the class docblock). The
     * language is the language of the prefix, or else the language of no
     * prefix. The result also has the type of the path.
     *
     * @return array{string, ?UrlType}
     */
    private function resolveWithin(string $within): array
    {
        if (null === $this->resolve || '' === $within) {
            return [$within, null];
        }
        $prefixes = $this->resolvedPrefixes();
        [$first, $rest] = array_pad(explode('/', $within, 2), 2, '');
        $langcode = '' === $first ? false : array_search($first, $prefixes, true);
        if (false === $langcode) {
            $langcode = array_search('', $prefixes, true);
            $prefix = '';
            $rest = $within;
        } else {
            $prefix = $first . '/';
        }
        $language = false === $langcode ? Bridge\Source\Edge\EdgeSet::LANGCODE_ALL : (string) $langcode;
        $resolved = ($this->resolve)('/' . $rest, $language);

        return [
            rtrim($prefix . ltrim($resolved, '/'), '/'),
            null === $this->urlType ? null : ($this->urlType)('/' . $rest, $language),
        ];
    }

    /**
     * @return list<array{url: string, origin: string, path: string}>
     */
    private function resolvedBases(): array
    {
        if (null === $this->bases) {
            $bases = [];
            foreach (($this->baseUrls)() as $url) {
                $parsed = Url::parse(trim($url));
                if (null === $parsed || null === $parsed->getAsciiHost() || !in_array($parsed->getScheme(), ['http', 'https'], true)) {
                    continue;
                }
                $origin = self::origin($parsed->getScheme(), $parsed->getAsciiHost(), $parsed->getPort());
                $path = rtrim(self::path(rawurldecode($parsed->getPath())), '/') . '/';
                $bases[$origin . $path] ??= ['url' => $origin . $path, 'origin' => $origin, 'path' => $path];
            }
            $this->bases = array_values($bases);
        }

        return $this->bases;
    }

    /**
     * @return array<string, string>
     */
    private function resolvedPrefixes(): array
    {
        return $this->prefixes ??= ($this->prefixUrls)();
    }

    /**
     * Removes the trailing dot of a host, since `example.com.` (fully
     * qualified) is the same host.
     */
    private static function origin(string $scheme, string $host, ?int $port): string
    {
        $port = null === $port || ('http' === $scheme && 80 === $port) || ('https' === $scheme && 443 === $port) ? '' : ':' . $port;

        return $scheme . '://' . rtrim(strtolower($host), '.') . $port;
    }

    /**
     * Normalises a path to a leading slash, no repeated slashes and no trailing
     * slash, except for the root.
     */
    private static function path(string $path): string
    {
        return '/' . trim(preg_replace('#/+#', '/', $path), '/');
    }
}

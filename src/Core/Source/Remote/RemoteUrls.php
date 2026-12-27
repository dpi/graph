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
 * Finds the resource a URL points to, such as a YouTube video.
 *
 * Each provider is asked in order (YouTube and Vimeo by default), and the
 * first one that recognises the URL gives the resource. So
 * `https://youtu.be/ID?si=…` and `https://m.youtube.com/watch?v=ID&t=42` give
 * the same video, with one canonical URL. Only the URL is read: no network
 * request is made.
 *
 * providerResource() returns null when no provider recognises the URL. resource() falls
 * back to treating the URL as a plain web page.
 */
final readonly class RemoteUrls
{
    /**
     * @var list<RemoteProviderInterface>
     */
    private array $providers;

    /**
     * @param Web $web
     *   the provider of a page that no provider of $providers recognises
     */
    public function __construct(
        private Web $web = new Web(),
        RemoteProviderInterface ...$providers,
    ) {
        // @todo actually provide a system in the container that populates $providers.
        $this->providers = [] === $providers ? [new YouTube(), new Vimeo()] : array_values($providers);
    }

    /**
     * The resource at $url, when a provider recognises the URL.
     *
     * Null for other URLs, and for non-http(s) values.
     */
    public function providerResource(string $url): ?RemoteResource
    {
        $parsed = RemoteUrl::parse($url);

        return null === $parsed ? null : $this->providerResourceOf($parsed);
    }

    /**
     * The resource at $url: a provider resource, or else the page (Web).
     *
     * Null for non-http(s) values.
     */
    public function resource(string $url): ?RemoteResource
    {
        $parsed = RemoteUrl::parse($url);

        return null === $parsed ? null : ($this->providerResourceOf($parsed) ?? $this->web->resource($parsed));
    }

    /**
     * Asks each provider in turn for the resource at a parsed URL.
     *
     * The URL is parsed once, by the caller, since parsing costs more than
     * every provider together.
     */
    private function providerResourceOf(RemoteUrl $parsed): ?RemoteResource
    {
        foreach ($this->providers as $provider) {
            $resource = $provider->resource($parsed);
            if (null !== $resource) {
                return $resource;
            }
        }

        return null;
    }
}

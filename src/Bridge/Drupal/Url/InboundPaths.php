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
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Routing\RequestContext;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Routing\Router;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\path_alias\AliasRepositoryInterface;
use Drupal\redirect\Entity\Redirect;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Writes a request path as the site writes the path that Drupal resolves to.
 *
 * A request may have a path such as `/About-Us` or `/NODE/12`. The path is
 * written as an alias as stored, else as the route path, else as a redirect
 * source as stored. A link, an alias and a redirect then agree.
 *
 * What a path resolves to is kept, per language, until reset(). Call reset()
 * when an alias or a redirect is saved or deleted.
 */
final class InboundPaths
{
    /**
     * @var array<string, array{string, ?UrlType}>
     *   the langcode and path => the path as the site writes the path, and the
     *   type of the path
     */
    private array $resolved = [];

    private ?Router $router = null;

    public function __construct(
        private readonly RouteProviderInterface $routeProvider,
        private readonly CurrentPathStack $currentPath,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LanguageManagerInterface $languageManager,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Connection $database,
        private readonly ?AliasRepositoryInterface $aliases = null,
    ) {
    }

    /**
     * Writes a path as the site writes the path that Drupal resolves the path
     * to.
     *
     * The class docblock describes how the path is written. The result has a
     * leading slash and no trailing slash.
     *
     * @param string $langcode
     *   the language of the request, from the path prefix. For no language
     *   (`und`, `zxx`, EdgeSet::LANGCODE_ALL), the site default language, as
     *   Drupal handles a request without a prefix.
     */
    public function resolve(string $path, string $langcode): string
    {
        return $this->read($path, $langcode)[0];
    }

    /**
     * Gets the type of a path, as resolve() resolves the path.
     *
     * The type is an alias, the page of an entity, or neither (null).
     *
     * @param string $langcode
     *   as for resolve()
     */
    public function urlType(string $path, string $langcode): ?UrlType
    {
        return $this->read($path, $langcode)[1];
    }

    /**
     * Forgets what each path resolves to, so each path is resolved again.
     *
     * Call this after an alias or a redirect changes.
     */
    public function reset(): void
    {
        $this->resolved = [];
    }

    /**
     * @return array{string, ?UrlType}
     *   the path as the site writes the path, and the type of the path
     */
    private function read(string $path, string $langcode): array
    {
        $path = '/' . trim($path, '/');
        if ('/' === $path) {
            return [$path, null];
        }
        if (in_array($langcode, [LanguageInterface::LANGCODE_NOT_SPECIFIED, LanguageInterface::LANGCODE_NOT_APPLICABLE, Bridge\Source\Edge\EdgeSet::LANGCODE_ALL], true)) {
            $langcode = $this->languageManager->getDefaultLanguage()->getId();
        }

        return $this->resolved[$langcode . ' ' . $path] ??= $this->alias($path, $langcode)
            ?? $this->routed($path)
            ?? [$this->redirectSource($path, $langcode) ?? $path, null];
    }

    /**
     * @return array{string, UrlType}|null
     */
    private function alias(string $path, string $langcode): ?array
    {
        $alias = $this->aliases?->lookupByAlias($path, $langcode)['alias'] ?? null;

        return is_string($alias) ? [$alias, UrlType::Alias] : null;
    }

    /**
     * Finds the source of a redirect from a path, as Redirect matches a request
     * path.
     *
     * Redirect matches case-insensitively, without the slashes at either end,
     * in the language or in no language.
     */
    private function redirectSource(string $path, string $langcode): ?string
    {
        if (!class_exists(Redirect::class) || !$this->entityTypeManager->hasDefinition('redirect')) {
            return null;
        }
        $source = $this->database->escapeLike(trim($path, '/'));
        $storage = $this->entityTypeManager->getStorage('redirect');
        $query = $storage->getQuery()->accessCheck(false)->condition('language', [$langcode, LanguageInterface::LANGCODE_NOT_SPECIFIED], 'IN');
        $query->condition($query->orConditionGroup()->condition('redirect_source.path', $source, 'LIKE')->condition('redirect_source.path', $source . '/', 'LIKE'));
        $ids = array_values(Bridge\Source\Load\QueryResults::ids($query->sort('rid')));
        if ([] === $ids) {
            return null;
        }

        // [whether in another language, whether with a query, the order made]
        // => the source
        $sources = [];
        foreach ($storage->loadMultiple($ids) as $redirect) {
            $stored = $redirect instanceof Redirect ? $redirect->getSource() : [];
            if (is_string($stored['path'] ?? null)) {
                $sources[] = [[$redirect->language()->getId() !== $langcode, [] !== ($stored['query'] ?? []), count($sources)], '/' . trim($stored['path'], '/')];
            }
        }
        $storage->resetCache($ids);
        usort($sources, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $sources[0][1] ?? null;
    }

    /**
     * Gets the path of the route that a path matches.
     *
     * The path is made again from the route and the path parameters. The route
     * matching is case-insensitive, and the result is the path as the route
     * writes the path.
     *
     * The path is matched without the router enhancers, so no parameter is
     * converted, nothing is loaded, and no access is checked. The canonical
     * route of an entity is the entity page.
     *
     * @return array{string, ?UrlType}|null
     */
    private function routed(string $path): ?array
    {
        if (null === $this->router) {
            $this->router = new Router($this->routeProvider, $this->currentPath);
            $this->router->setContext(new RequestContext());
        }
        try {
            // encoded, as in a request path. The inbound processing of the path
            // decodes the path.
            $match = $this->router->matchRequest(Request::create(implode('/', array_map(rawurlencode(...), explode('/', $path)))));
        } catch (\Exception) {
            return null;
        }
        $route = $match[RouteObjectInterface::ROUTE_OBJECT] ?? null;
        $name = $match[RouteObjectInterface::ROUTE_NAME] ?? null;
        if (!$route instanceof Route || !is_string($name)) {
            return null;
        }
        $parameters = array_intersect_key($match, array_flip($route->compile()->getPathVariables()));
        try {
            return [
                '/' . trim($this->urlGenerator->getPathFromRoute($name, $parameters), '/'),
                1 === preg_match('/^entity\.[^.]+\.canonical$/', $name) ? UrlType::Canonical : null,
            ];
        } catch (\Exception) {
            return null;
        }
    }
}

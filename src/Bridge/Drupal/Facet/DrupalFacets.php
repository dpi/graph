<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Facet;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Source;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Layout\LayoutDefinition;
use Drupal\Core\Layout\LayoutPluginManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The facets of the nodes that the site sources and listeners add.
 *
 * The facets are:
 *
 * - one facet of the embedded nodes and one of the locators, by the node `kind`
 * - one facet per type of node, by the node `type`
 * - one narrower facet per `bundle` of each type: the bundles of an entity
 *   type, the layouts of a section, or the base URLs of a URL
 */
final class DrupalFacets
{
    /**
     * Builds a facet per content entity type, and one per bundle of each type.
     *
     * @param list<string> $entityTypeIds
     */
    public static function entityTypes(EntityTypeManagerInterface $entityTypeManager, EntityTypeBundleInfoInterface $bundleInfo, array $entityTypeIds): Source\Facet\Facets
    {
        $facets = [];
        foreach ($entityTypeIds as $entityTypeId) {
            $definition = $entityTypeManager->getDefinition($entityTypeId, false);
            if (null === $definition) {
                continue;
            }
            $bundles = [];
            foreach ($bundleInfo->getBundleInfo($entityTypeId) as $bundle => $info) {
                $label = $info['label'] ?? null;
                $bundles[] = new Source\Facet\Facet(
                    selector: Filter\Selector::ofProps(['type' => $entityTypeId, 'bundle' => (string) $bundle]),
                    label: is_scalar($label) || $label instanceof \Stringable ? (string) $label : (string) $bundle,
                );
            }
            $facets[] = new Source\Facet\Facet(
                selector: Filter\Selector::ofProps(['type' => $entityTypeId]),
                label: $definition->getLabel(),
                pluralLabel: $definition->getPluralLabel(),
                children: new Source\Facet\Facets(...$bundles),
            );
        }

        return new Source\Facet\Facets(...$facets);
    }

    /**
     * Builds a facet of the files on disk and one of the files in Flysystem,
     * each with a facet per scheme.
     *
     * Skips a kind of file system that the site does not have.
     */
    public static function files(Source\FileSystem\FileSystems $fileSystems): Source\Facet\Facets
    {
        $schemes = [Source\FileSystem\LocalFileNode::FILE_SYSTEM => [], Source\FileSystem\FlysystemFileNode::FILE_SYSTEM => []];
        foreach ($fileSystems as $scheme => $system) {
            $fileSystem = match (true) {
                $system instanceof Source\FileSystem\LocalFileSystem => Source\FileSystem\LocalFileNode::FILE_SYSTEM,
                $system instanceof Source\FileSystem\FlysystemFileSystem => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM,
                default => null,
            };
            if (null !== $fileSystem) {
                $schemes[$fileSystem][] = new Source\Facet\Facet(
                    selector: Filter\Selector::ofProps(['fileSystem' => $fileSystem, 'scheme' => (string) $scheme]),
                    label: "{$scheme}://",
                );
            }
        }

        $facets = [];
        if ([] !== $schemes[Source\FileSystem\LocalFileNode::FILE_SYSTEM]) {
            $facets[] = new Source\Facet\Facet(
                selector: Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM]),
                label: new TranslatableMarkup('File on disk'),
                pluralLabel: new TranslatableMarkup('Files on disk'),
                children: new Source\Facet\Facets(...$schemes[Source\FileSystem\LocalFileNode::FILE_SYSTEM]),
            );
        }
        if ([] !== $schemes[Source\FileSystem\FlysystemFileNode::FILE_SYSTEM]) {
            $facets[] = new Source\Facet\Facet(
                selector: Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM]),
                label: new TranslatableMarkup('Flysystem file'),
                pluralLabel: new TranslatableMarkup('Flysystem files'),
                children: new Source\Facet\Facets(...$schemes[Source\FileSystem\FlysystemFileNode::FILE_SYSTEM]),
            );
        }

        return new Source\Facet\Facets(...$facets);
    }

    /**
     * Builds a facet of Layout Builder sections, with a facet per layout that
     * Layout Builder offers.
     *
     * The internal blank layout is not offered, so has no facet.
     */
    public static function sections(?LayoutPluginManagerInterface $layouts): Source\Facet\Facet
    {
        $children = [];
        foreach ($layouts?->getFilteredDefinitions('layout_builder') ?? [] as $id => $layout) {
            if ($layout instanceof LayoutDefinition) {
                $children[] = new Source\Facet\Facet(
                    selector: Filter\Selector::ofProps(['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE, 'bundle' => (string) $id]),
                    label: (string) $layout->getLabel(),
                );
            }
        }

        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE]),
            label: new TranslatableMarkup('Layout Builder section'),
            pluralLabel: new TranslatableMarkup('Layout Builder sections'),
            children: new Source\Facet\Facets(...$children),
        );
    }

    /**
     * Builds a facet of remote media, with a facet per provider.
     */
    public static function remote(): Source\Facet\Facet
    {
        $provider = static fn (string $provider, TranslatableMarkup $label): Source\Facet\Facet => new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE, 'provider' => $provider]),
            label: $label,
        );

        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE]),
            label: new TranslatableMarkup('Remote media'),
            children: new Source\Facet\Facets(
                $provider(Source\Remote\YouTube::PROVIDER, new TranslatableMarkup('YouTube')),
                $provider(Source\Remote\Vimeo::PROVIDER, new TranslatableMarkup('Vimeo')),
                $provider(Source\Remote\Web::PROVIDER, new TranslatableMarkup('Other sites')),
            ),
        );
    }

    /**
     * Builds a facet of the site URLs, with a facet per UrlType and per base URL.
     */
    public static function urls(Bridge\Url\SiteUrls $urls): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['type' => Bridge\Node\UrlNode::NODE_TYPE]),
            label: new TranslatableMarkup('Site URL'),
            pluralLabel: new TranslatableMarkup('Site URLs'),
            children: new Source\Facet\Facets(
                new Source\Facet\Facet(
                    selector: Filter\Selector::ofProps(['type' => Bridge\Node\UrlNode::NODE_TYPE, 'urlType' => Bridge\Url\UrlType::Canonical->value]),
                    label: new TranslatableMarkup('Canonical URL'),
                ),
                new Source\Facet\Facet(
                    selector: Filter\Selector::ofProps(['type' => Bridge\Node\UrlNode::NODE_TYPE, 'urlType' => Bridge\Url\UrlType::Alias->value]),
                    label: new TranslatableMarkup('URL alias'),
                ),
                ...array_map(
                    static fn (string $base): Source\Facet\Facet => new Source\Facet\Facet(
                        selector: Filter\Selector::ofProps(['type' => Bridge\Node\UrlNode::NODE_TYPE, 'bundle' => $base]),
                        label: $base,
                    ),
                    $urls->bases(),
                ),
            ),
        );
    }

    /**
     * Builds a facet of links as written, before normalising.
     */
    public static function verbatimLinks(): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['type' => Bridge\Node\VerbatimLinkNode::NODE_TYPE]),
            label: new TranslatableMarkup('Verbatim link'),
            pluralLabel: new TranslatableMarkup('Verbatim links'),
        );
    }

    /**
     * Builds a facet of the nodes that only exist inside another node (EntityKind::Embedded).
     *
     * For example: paragraphs, inline blocks, Layout Builder sections.
     */
    public static function embedded(): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Embedded->value]),
            label: new TranslatableMarkup('Embedded content'),
        );
    }

    /**
     * Builds a facet of the nodes that lead on to what the node locates (EntityKind::Locator).
     *
     * For example: the site URLs, links as written, and the front page.
     */
    public static function locators(): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Locator->value]),
            label: new TranslatableMarkup('URLs and links'),
        );
    }

    public static function front(): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['type' => Bridge\Node\FrontNode::NODE_TYPE]),
            label: new TranslatableMarkup('Front page'),
        );
    }
}

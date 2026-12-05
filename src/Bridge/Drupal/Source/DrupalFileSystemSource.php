<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * The site `filesystem` source: the files on disk.
 *
 * The dpi/graph-core FileSystemSource finds the files on disk. Each file on
 * disk is a separate manifest, with the file-on-disk node as the manifest
 * origin. What the site knows of each file on disk is added on top, such as
 * whether a file entity references it.
 *
 * The entity source (EntityGraphSource) adds the edge from a file entity to the
 * file on disk, and the link from a text field to a file on disk.
 */
#[Source\AsGraphSource(
    name: 'filesystem',
    label: 'Files on disk',
    description: 'Each file in the file systems, such as public, private and Flysystem storage.',
)]
final class DrupalFileSystemSource implements Sync\ManifestSourceInterface, Source\Facet\FacetProviderInterface
{
    use Sync\FromManifests;

    /**
     * The file-on-disk node property when no file entity references it.
     */
    public const ORPHANED = 'orphaned';

    /**
     * The number of files on disk to check against the file entities at a time.
     */
    private const FILE_CHUNK = 500;

    /**
     * Gets the files on disk that the file systems list.
     */
    private readonly Source\FileSystem\FileSystemSource $files;

    public function __construct(
        private readonly Source\FileSystem\FileSystems $fileSystems,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
        $this->files = new Source\FileSystem\FileSystemSource($fileSystems);
    }

    public function nodeCount(): int
    {
        return $this->files->nodeCount();
    }

    /**
     * Gets the facets of the files on disk, by kind of file system and by scheme.
     */
    public function facets(): Source\Facet\Facets
    {
        return Bridge\Facet\DrupalFacets::files($this->fileSystems);
    }

    /**
     * @return \Generator<Sync\Manifest>
     *   the manifest of each file on disk
     */
    public function manifests(): \Generator
    {
        foreach ($this->ownership() as [$file, $props, $owned]) {
            $manifest = new Sync\Manifest($file->id());
            $manifest->addNode(
                node: $file,
                props: null === $owned
                    ? $props
                    : $props->with([self::ORPHANED => !$owned]),
            );

            yield $manifest;
        }
    }

    /**
     * Gets each file on disk with whether a file entity references the file.
     *
     * The files are checked against the file entities in chunks of FILE_CHUNK
     * files, with one query per chunk.
     *
     * @return \Generator<array{Source\FileSystem\FileNodeInterface, Props\NodePropsInterface, bool|null}>
     *   the file node, the file node props, and true when a file entity
     *   references the file. The third value is null when the site has no file
     *   entity type.
     */
    private function ownership(): \Generator
    {
        $fileEntities = $this->entityTypeManager->hasDefinition('file');
        $nodes = $this->files->nodes();
        while ($nodes->valid()) {
            $chunk = [];
            for (; $nodes->valid() && count($chunk) < self::FILE_CHUNK; $nodes->next()) {
                $chunk[] = [$nodes->key(), $nodes->current()];
            }

            $owned = $fileEntities
                ? $this->ownedFiles(array_column($chunk, 0))
                : null;
            foreach ($chunk as [$file, $props]) {
                yield [$file, $props, $owned?->has($file->id())];
            }
        }
    }

    /**
     * Finds the files on disk that file entities reference.
     *
     * One query matches the file entity uris against the uris of the files.
     *
     * @param iterable<Source\FileSystem\FileNodeInterface> $files
     *   the files on disk to check
     *
     * @return Id\IdSet<Id\NodeId>
     *   the node ids of the files that file entities reference
     */
    private function ownedFiles(iterable $files): Id\IdSet
    {
        $ids = [];
        foreach ($files as $file) {
            $ids[(string) $file->uri()] = $file->id();
        }

        /** @var Id\IdSet<Id\NodeId> $owned */
        $owned = new Id\IdSet();
        if ([] === $ids) {
            return $owned;
        }

        $query = $this->ids->aggregateQuery(entityTypeId: 'file')
            ->condition(EntityGraphSource::FILE_URI_FIELD, array_keys($ids), 'IN')
            ->groupBy(EntityGraphSource::FILE_URI_FIELD);
        foreach (Load\QueryResults::rows($query->execute()) as $row) {
            $uri = $row[EntityGraphSource::FILE_URI_FIELD] ?? null;
            if (is_string($uri) && isset($ids[$uri])) {
                $owned->add($ids[$uri]);
            }
        }

        return $owned;
    }
}

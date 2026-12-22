<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\SharedMediaFiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\MediaFileLink;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Display\GraphEntities;

/**
 * The Shared media files report.
 *
 * The report lists the file entities that two or more media items are of. The file entities are in `uri` order, each
 * with the media items. Cloning a media item or a migration can create such media. Deleting one of the media items can
 * delete the file of the other media items.
 *
 * The media items and the files are read from the map (MediaFileMap), and filtered by the file `uri`.
 *
 * @implements Reports\FileReportInterface<Reports\SharedMediaFiles\SharedMediaFileCollection>
 *
 * @internal
 */
final readonly class SharedMediaFiles implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private MediaFileMap $map,
    private GraphEntities $entities,
    private Reports\EntityPages $pages,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): SharedMediaFileCollection {
    return new SharedMediaFileCollection(
      query: $query,
      count: fn(): int => \count($this->shared($query)),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'file-id' => new TranslatableMarkup('File ID'),
        'label' => new TranslatableMarkup('File'),
        'uri' => new TranslatableMarkup('URI'),
        'media' => new TranslatableMarkup('Media'),
      ],
      entries: $this->entries($query),
      row: static fn(SharedMediaFile $file): array => [
        'file-id' => $file->fileId,
        'label' => Export\ExportLink::of($file->label, $file->url, $file->graph),
        'uri' => $file->uri,
        'media' => Export\ExportTable::referrers($file->media),
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\SharedMediaFiles\SharedMediaFile>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $shared = $this->shared($query);

    $entries = [];
    foreach ($this->pages->loaded($query->slice($shared), self::entityNodes(...)) as $links) {
      $file = $links[0]->file;
      \assert($file !== NULL);
      $fileProps = $links[0]->fileProps;
      $fileId = $links[0]->fileProps?->string('entityId') ?? $file->value;
      $media = [];
      foreach ($links as $link) {
        $media[] = new Reports\Referrer(
          label: $link->props->string('label') ?? $link->media->drupalEntity->id,
          url: $this->entities->url($link->media, $link->props),
          graph: $this->files->graph($link->media->id()),
        );
      }
      $entries[] = new SharedMediaFile(
        fileId: $fileId,
        label: $links[0]->fileProps?->string('label') ?? $fileId,
        uri: $links[0]->fileProps?->string('uri') ?? '',
        url: $fileProps === NULL ? NULL : $this->pages->view(Bridge\Node\DrupalEntityNode::fromStored($file, $fileProps), $fileProps),
        graph: $this->files->graph($file),
        media: $media,
      );
    }

    return [\count($shared), $entries];
  }

  /**
   * Gets the entity nodes of the media of a file entity, then the node of the file entity.
   *
   * @param non-empty-list<\Drupal\auditfiles\MediaFileLink> $links
   *   The media of the file entity.
   *
   * @return list<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode>
   *   The nodes.
   */
  private static function entityNodes(array $links): array {
    $nodes = \array_map(static fn (MediaFileLink $link): Bridge\Node\DrupalEntityNode => $link->media, $links);
    $file = $links[0]->file;
    $fileProps = $links[0]->fileProps;

    return $file === NULL || $fileProps === NULL ? $nodes : [...$nodes, Bridge\Node\DrupalEntityNode::fromStored($file, $fileProps)];
  }

  /**
   * Finds the media of each file entity that two or more media items are of.
   *
   * The file entities match the query filter by `uri` and props, and are in `uri` order. The media items of each file
   * entity are in label order.
   *
   * @return array<string, non-empty-list<\Drupal\auditfiles\MediaFileLink>>
   *   The media of each file entity, keyed by sort key.
   */
  private function shared(Reports\ReportQuery $query): array {
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, non-empty-list<\Drupal\auditfiles\MediaFileLink>> $byFile */
    $byFile = new Id\IdMap();
    foreach ($this->map->links() as $link) {
      if ($link->file !== NULL && $link->fileExists()) {
        $byFile[$link->file] = [...$byFile->get($link->file, []), $link];
      }
    }

    $search = $query->search === NULL ? NULL : \mb_strtolower($query->search);
    $shared = [];
    foreach ($byFile as $file => $links) {
      $uri = $links[0]->fileProps?->string('uri') ?? '';
      $fileProps = $links[0]->fileProps;
      if (\count($links) < 2 || ($search !== NULL && !\str_contains(\mb_strtolower($uri), $search)) || ($query->conditions !== [] && ($fileProps === NULL || !$query->matches($fileProps)))) {
        continue;
      }
      \usort($links, static fn ($a, $b): int => [$a->props->string('label') ?? '', $a->media->id()->value] <=> [$b->props->string('label') ?? '', $b->media->id()->value]);
      $shared[$uri . "\0" . $file->value] = $links;
    }
    \ksort($shared, \SORT_STRING);

    return $shared;
  }

}

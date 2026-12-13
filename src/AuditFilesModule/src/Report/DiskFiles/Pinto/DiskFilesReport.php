<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles\Pinto;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileSystemKind;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Files on disk page (auditfiles_disk_files).
 *
 * The page has, in order:
 * - the Export actions.
 * - the filters: every file or by directory, and the kind of file system.
 * - by directory, the trail and the subdirectories.
 * - the files, then the pager.
 *
 * Each link fetches the filtered page with htmx, and updates the page URL to the filter. Without JavaScript, each link
 * is a plain link. Each link keeps the props filter (DiskFileFilter::$propsFilter).
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'export', fillValueFromThemeObjectClassPropertyWhenEmpty: 'export'),
  new Slot(name: 'filters', fillValueFromThemeObjectClassPropertyWhenEmpty: 'filters'),
  new Slot(name: 'trail', fillValueFromThemeObjectClassPropertyWhenEmpty: 'trail'),
  new Slot(name: 'directories', fillValueFromThemeObjectClassPropertyWhenEmpty: 'directories'),
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class DiskFilesReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

  use DrupalInvokableSlotsTrait;
  use StringTranslationTrait;

  /**
   * The id of the report element (auditfiles-disk-files.html.twig).
   *
   * Each link replaces the element with the same element from the response.
   */
  public const ID = 'auditfiles-disk-files';

  /**
   * The filters: every file or by directory, and the kind of file system.
   *
   * Each filter is a link to the filtered page.
   *
   * @var array<string, mixed>
   */
  public readonly array $filters;

  /**
   * The Export actions of the files that the filters select.
   *
   * An empty array without the exporter.
   *
   * @var array<string, mixed>
   */
  public readonly array $export;

  /**
   * By directory, the parents of the directory, then the directory.
   *
   * Each parent is a link. An empty array for every file.
   *
   * @var array<string, mixed>
   */
  public readonly array $trail;

  /**
   * By directory, the table of the subdirectories of the directory.
   *
   * An empty array for every file, and for a directory without subdirectories.
   *
   * @var array<string, mixed>
   */
  public readonly array $directories;

  /**
   * The table of the entries on the page.
   *
   * An empty array by directory without a scheme.
   *
   * @var array<string, mixed>
   */
  public readonly array $table;

  /**
   * The pager of the entries.
   *
   * An empty array without the table.
   *
   * @var array<string, mixed>
   */
  public readonly array $pager;

  /**
   * @param Reports\DiskFiles\DiskFileFilter $filter
   *   Selects the files that the page lists.
   * @param \Closure(): iterable<Reports\DiskFiles\DiskFile> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   * @param list<Reports\DiskFiles\DiskDirectory> $directories
   *   By directory, the subdirectories (DiskFiles::directories()).
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats when each file was modified.
   * @param list<Export\ExportFormatInterface> $formats
   *   The export formats. An empty list without the exporter.
   */
  public function __construct(
    Reports\DiskFiles\DiskFileFilter $filter,
    \Closure $entries,
    array $directories,
    DateFormatterInterface $dateFormatter,
    array $formats = [],
  ) {
    $listsFiles = !$filter->byDirectory || $filter->scheme !== NULL;
    $filters = [
      // The htmx attributes of the links (htmx()) do not attach the htmx library, so the library is attached here.
      '#attached' => ['library' => ['core/drupal.htmx']],
      'mode' => self::links($this->t('Show'), [
        [$this->t('Every file'), $filter->withByDirectory(FALSE), !$filter->byDirectory],
        [$this->t('By directory'), $filter->withByDirectory(TRUE), $filter->byDirectory],
      ]),
      'file_system' => self::links($this->t('File system'), [
        [$this->t('All'), $filter->withKind(NULL), $filter->kind === NULL],
        ...\array_map(static fn(FileSystemKind $kind): array => [$kind->label(), $filter->withKind($kind), $filter->kind === $kind], FileSystemKind::cases()),
      ]),
    ];
    $this->filters = $filters;
    $this->export = self::exportActions($filter, $formats);
    $this->trail = $filter->byDirectory ? self::trail($filter) : [];

    $this->directories = $this->directoryTable($filter, $directories);

    $rows = [];
    foreach ($listsFiles ? $entries() : [] as $file) {
      $rows[] = [
        Reports\FileReportTable::cell($file->graph, $filter->byDirectory ? $file->name : $file->uri, $file->url),
        $file->kind?->label() ?? '',
        $file->size !== NULL ? ByteSizeMarkup::create($file->size) : '',
        $file->modified !== NULL ? $dateFormatter->format($file->modified, 'short') : '',
        match ($file->fileEntity) {
          TRUE => $this->t('Yes'),
          FALSE => $this->t('No'),
          NULL => '',
        },
      ];
    }
    $this->table = $listsFiles ? [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('File'), $this->t('File system'), $this->t('Size'), $this->t('Modified'), $this->t('File entity')],
      '#rows' => $rows,
      '#empty' => $filter->byDirectory ? $this->t('The directory has no files.') : $this->t('The graph has no files on disk.'),
    ] : [];
    $pager = [];
    if ($listsFiles) {
      // The pager builds the pager links, so the links are boosted instead. Each link requests the whole page, and only
      // the report is replaced.
      $pager = ['#type' => 'container', 'pager' => ['#type' => 'pager']];
      (new Htmx())
        ->boost()
        ->select('#' . self::ID)
        ->target('#' . self::ID)
        ->swap('outerHTML')
        ->applyTo($pager);
    }
    $this->pager = $pager;

    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

  /**
   * Gets the page URL of a filter.
   */
  public static function url(Reports\DiskFiles\DiskFileFilter $filter): Url {
    return Url::fromRoute('auditfiles.disk_files', [], ['query' => $filter->query()]);
  }

  /**
   * Builds the htmx attributes of a link to the page of a filter.
   *
   * The link fetches the main content of the page, replaces the report with the report from the response, and pushes
   * the page URL.
   *
   * @return array<string, mixed>
   *   The link attributes.
   */
  public static function htmx(Reports\DiskFiles\DiskFileFilter $filter): array {
    return (new Htmx())
      ->get(self::url($filter))
      ->onlyMainContent()
      ->select('#' . self::ID)
      ->target('#' . self::ID)
      ->swap('outerHTML')
      ->pushUrl(self::url($filter))
      ->getAttributes()
      ->toArray();
  }

  /**
   * Builds the Export actions of the files that a filter selects.
   *
   * Each format has an action. The markup is the same as the Export actions of the other report pages
   * (menu_local_action). By directory without a scheme, the page lists the schemes rather than files. So the export
   * has every file of the file system kind of the filter.
   *
   * The actions are plain links, which download the export rather than replace the report. The actions are inside the
   * report, so the actions are replaced together with the report, and always match the filters.
   *
   * @param Reports\DiskFiles\DiskFileFilter $filter
   *   Selects the files that the page lists.
   * @param list<Export\ExportFormatInterface> $formats
   *   The formats.
   *
   * @return array<string, mixed>
   *   A render array of menu_local_action items. An empty array without a format.
   */
  private static function exportActions(Reports\DiskFiles\DiskFileFilter $filter, array $formats): array {
    if ($formats === []) {
      return [];
    }
    if ($filter->byDirectory && $filter->scheme === NULL) {
      $filter = $filter->withByDirectory(FALSE);
    }
    $actions = [
      '#type' => 'html_tag',
      '#tag' => 'ul',
      '#attributes' => ['class' => ['action-links']],
    ];
    foreach ($formats as $format) {
      $actions[$format->id()] = [
        '#theme' => 'menu_local_action',
        '#link' => [
          'title' => new TranslatableMarkup('Export @format', ['@format' => $format->label()]),
          'url' => Url::fromRoute('auditfiles.disk_files' . Export\ExportRoutes::ROUTE_SUFFIX, ['format' => $format->id()], ['query' => $filter->query()]),
        ],
      ];
    }

    return $actions;
  }

  /**
   * Builds the table of the subdirectories.
   *
   * Each row has a link to the directory, the number of files below, and the total size.
   *
   * @param Reports\DiskFiles\DiskFileFilter $filter
   *   Selects the files that the page lists.
   * @param list<Reports\DiskFiles\DiskDirectory> $directories
   *   The subdirectories.
   *
   * @return array<string, mixed>
   *   A render array. An empty array for every file, and for a directory without subdirectories.
   */
  private function directoryTable(Reports\DiskFiles\DiskFileFilter $filter, array $directories): array {
    if (!$filter->byDirectory || ($directories === [] && $filter->scheme !== NULL)) {
      return [];
    }
    $rows = [];
    foreach ($directories as $directory) {
      $subdirectory = $filter->withDirectory($directory->scheme, $directory->directory);
      $rows[] = [
        Reports\FileReportTable::cell(NULL, $directory->name(), self::url($subdirectory)->setOption('attributes', self::htmx($subdirectory))),
        $directory->files,
        ByteSizeMarkup::create($directory->size),
      ];
    }

    return [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$filter->scheme === NULL ? $this->t('Scheme') : $this->t('Directory'), $this->t('Files'), $this->t('Size')],
      '#rows' => $rows,
      '#empty' => $this->t('The graph has no files on disk.'),
    ];
  }

  /**
   * Builds the trail of a directory.
   *
   * The trail has the schemes, the root of the scheme, then each parent, then the directory. Each item except the
   * directory is a link.
   *
   * @return array<string, mixed>
   *   A render array (links).
   */
  private static function trail(Reports\DiskFiles\DiskFileFilter $filter): array {
    $trail = [[new TranslatableMarkup('Schemes'), $filter->withDirectory(NULL), $filter->scheme === NULL]];
    if ($filter->scheme !== NULL) {
      $trail[] = [$filter->scheme . '://', $filter->withDirectory($filter->scheme), $filter->directory === ''];
      $parents = [];
      foreach ($filter->directory === '' ? [] : \explode('/', $filter->directory) as $segment) {
        $parents[] = $segment;
        $directory = \implode('/', $parents);
        $trail[] = [$segment, $filter->withDirectory($filter->scheme, $directory), $directory === $filter->directory];
      }
    }

    return self::links(new TranslatableMarkup('Directory'), $trail);
  }

  /**
   * Builds links to the page, one for each filter.
   *
   * The link of the current filter of the page is not linked.
   *
   * @param \Stringable|string $heading
   *   The heading of the links.
   * @param list<array{\Stringable|string, Reports\DiskFiles\DiskFileFilter, bool}> $links
   *   The text and filter of each link, and whether the filter is the current filter of the page.
   *
   * @return array<string, mixed>
   *   A render array (links).
   */
  private static function links(\Stringable|string $heading, array $links): array {
    $items = [];
    foreach ($links as [$text, $filter, $current]) {
      $items[] = $current
        ? ['title' => $text, 'attributes' => ['class' => ['is-active'], 'aria-current' => 'page']]
        : ['title' => $text, 'url' => self::url($filter), 'attributes' => self::htmx($filter)];
    }

    return [
      '#theme' => 'links',
      '#links' => $items,
      '#heading' => ['text' => $heading, 'level' => 'h3'],
      '#attributes' => ['class' => ['inline']],
    ];
  }

}

<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\OrphanedFiles\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Orphaned files page (auditfiles_orphaned_files).
 *
 * The page lists the files that no file entity has. The table has each file, the size and when the file was modified,
 * then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class OrphanedFilesReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

  use DrupalInvokableSlotsTrait;
  use StringTranslationTrait;

  /**
   * The table of the entries on the page.
   *
   * @var array<string, mixed>
   */
  public readonly array $table;

  /**
   * The pager of the entries.
   *
   * @var array<string, mixed>
   */
  public readonly array $pager;

  /**
   * @param \Closure(): iterable<Reports\OrphanedFiles\OrphanedFile> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats when each file was modified.
   */
  public function __construct(
    \Closure $entries,
    DateFormatterInterface $dateFormatter,
  ) {
    $rows = [];
    foreach ($entries() as $file) {
      $rows[] = [
        Reports\FileReportTable::cell($file->graph, $file->uri, $file->url),
        $file->size !== NULL ? ByteSizeMarkup::create($file->size) : '',
        $file->modified !== NULL ? $dateFormatter->format($file->modified, 'short') : '',
      ];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('File'), $this->t('Size'), $this->t('Modified')],
      '#rows' => $rows,
      '#empty' => $this->t('Every file has a file entity.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}

<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesOutsideMedia\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Files outside media page (auditfiles_files_outside_media).
 *
 * The page lists the file entities that no media item is of. The table has each file entity, the `uri` and the
 * referrers that use the file, then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class FilesOutsideMediaReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<Reports\FilesOutsideMedia\FileOutsideMedia> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   */
  public function __construct(
    \Closure $entries,
  ) {
    $rows = [];
    foreach ($entries() as $file) {
      $rows[] = [Reports\FileReportTable::cell($file->graph, $file->label, $file->url), Reports\FileReportTable::text($file->uri), Reports\FileReportTable::usedBy($file->usedBy)];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('File'), $this->t('URI'), $this->t('Used by')],
      '#rows' => $rows,
      '#empty' => $this->t('A media item is of every file entity.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}

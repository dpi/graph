<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MediaFiles\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Media files page (auditfiles_media_files).
 *
 * The page lists every media item whose source is a file entity. The table has each media item and the media type, then
 * the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class MediaFilesReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<Reports\MediaFiles\MediaFile> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   */
  public function __construct(
    \Closure $entries,
  ) {
    $rows = [];
    foreach ($entries() as $media) {
      $rows[] = [Reports\FileReportTable::cell($media->graph, $media->label), $media->bundle];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('Media'), $this->t('Media type')],
      '#rows' => $rows,
      '#empty' => $this->t('The graph has no media of a file.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}

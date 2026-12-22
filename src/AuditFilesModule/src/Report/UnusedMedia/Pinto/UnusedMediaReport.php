<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UnusedMedia\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Unused media page (auditfiles_unused_media).
 *
 * The page lists the media items of a file that nothing references or embeds. The table has each media item, the media
 * type and the Edit link, then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class UnusedMediaReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<Reports\UnusedMedia\UnusedMediaItem> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   * @param Reports\FileReportTable $table
   *   Builds the operations cell of each row.
   */
  public function __construct(
    \Closure $entries,
    Reports\FileReportTable $table,
  ) {
    $rows = [];
    foreach ($entries() as $media) {
      $rows[] = [Reports\FileReportTable::cell($media->graph, $media->label, $media->url), $media->bundleLabel, $table->operations($media->edit)];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('Media'), $this->t('Media type'), $this->t('Operations')],
      '#rows' => $rows,
      '#empty' => $this->t('Content references or embeds every media item of a file.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}

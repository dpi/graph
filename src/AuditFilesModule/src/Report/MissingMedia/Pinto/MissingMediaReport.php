<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingMedia\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Missing media page (auditfiles_missing_media).
 *
 * The page lists the references and embeds in content of media items that do not exist. The table has the missing media
 * item, the referrer, the field and kind of reference, and the Edit link of the referrer, then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class MissingMediaReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<\Drupal\graph\Report\BrokenReference> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   * @param Reports\FileReportTable $table
   *   Builds the operations cell of each row.
   */
  public function __construct(
    \Closure $entries,
    Reports\FileReportTable $table,
  ) {
    $rows = [];
    foreach ($entries() as $reference) {
      $missing = $reference->byUuid
        ? $this->t('Media with uuid @uuid', ['@uuid' => $reference->missing])
        : $this->t('Media @id', ['@id' => $reference->missing]);
      $referrer = $reference->referrer !== '' ? $reference->referrer : (string) $this->t('Not viewable');
      $rows[] = [
        Reports\FileReportTable::text($missing),
        Reports\FileReportTable::cell($reference->referrerGraph, $referrer, $reference->referrerUrl),
        $reference->field ?? '',
        $reference->relation,
        $table->operations($reference->referrerEdit),
      ];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('Missing media'), $this->t('Referenced by'), $this->t('Field'), $this->t('Relation'), $this->t('Operations')],
      '#rows' => $rows,
      '#empty' => $this->t('Every media item content references or embeds exists.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}

<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ReferencedNotUsed\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Untracked files page (auditfiles_referenced_not_used).
 *
 * The page lists the file entities that content references and that Drupal records no usage of. The table has each file
 * entity, the `uri` and the referrers that use the file, then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
  new Slot(name: 'graph', fillValueFromThemeObjectClassPropertyWhenEmpty: 'graph'),
])]
final class ReferencedNotUsedReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<Reports\ReferencedNotUsed\ReferencedNotUsedFile> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   * @param string|null $graph
   *   The URL of the page that adds the file usage source to the audited graph (FileUsageGraphs::graphUrl()). NULL
   *   when the audited graph has the source.
   */
  public function __construct(
    \Closure $entries,
    public readonly ?string $graph,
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
      '#empty' => $this->t('Drupal records usage of every file content references.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag. Adding the source to the graph config does not invalidate a
    // cache tag either.
    $this->mergeCacheMaxAge(0);
  }

}

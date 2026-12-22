<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotReferenced\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Stale usage page (auditfiles_used_not_referenced).
 *
 * The page lists the file entities that Drupal records usage of and that no content references. The table has each file
 * entity, the `uri` and the usage, then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
  new Slot(name: 'graph', fillValueFromThemeObjectClassPropertyWhenEmpty: 'graph'),
])]
final class UsedNotReferencedReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<Reports\UsedNotReferenced\UsedNotReferencedFile> $entries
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
      $rows[] = [Reports\FileReportTable::cell($file->graph, $file->label, $file->url), Reports\FileReportTable::text($file->uri), Reports\FileReportTable::usage($file->usage)];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('File'), $this->t('URI'), $this->t('Usage')],
      '#rows' => $rows,
      '#empty' => $this->t('Content references every file Drupal records usage of.'),
    ];
    $this->pager = ['#type' => 'pager'];

    // The graph changes without invalidating a cache tag. Adding the source to the graph config does not invalidate a
    // cache tag either.
    $this->mergeCacheMaxAge(0);
  }

}

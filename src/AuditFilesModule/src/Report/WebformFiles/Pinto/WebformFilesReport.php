<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\WebformFiles\Pinto;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Webform files page (auditfiles_webform_files).
 *
 * The table has each file, the webform, the submission, the user who made the submission and the webform element of
 * the upload, then the pager.
 *
 * @internal
 */
#[Css('auditfiles-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
  new Slot(name: 'available', fillValueFromThemeObjectClassPropertyWhenEmpty: 'available'),
])]
final class WebformFilesReport implements Reports\FileReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param \Closure(): iterable<Reports\WebformFiles\WebformFile> $entries
   *   The page of entries, in report order (FileReportTable::entries()).
   * @param bool $available
   *   Whether the Webform module is installed.
   */
  public function __construct(
    \Closure $entries,
    public readonly bool $available = TRUE,
  ) {
    $rows = [];
    foreach ($available ? $entries() : [] as $file) {
      $rows[] = [
        Reports\FileReportTable::cell($file->graph, $file->label, $file->url),
        Reports\FileReportTable::text($file->uri),
        $file->webformUrl === NULL ? $file->webform : Link::fromTextAndUrl($file->webform, $file->webformUrl),
        Reports\FileReportTable::cell($file->submissionGraph, $file->submission, $file->submissionUrl),
        $file->ownerUrl === NULL ? $file->owner : Link::fromTextAndUrl($file->owner, $file->ownerUrl),
        $file->element,
      ];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['auditfiles-report']],
      '#header' => [$this->t('File'), $this->t('URI'), $this->t('Webform'), $this->t('Submission'), $this->t('Submitted by'), $this->t('Element')],
      '#rows' => $rows,
      '#empty' => $this->t('The graph has no files uploaded with a webform submission. The audited graph needs the Webform feature enabled.'),
    ];
    $this->pager = ['#type' => 'pager'];
    // The graph changes without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}

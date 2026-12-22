<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingMedia;

use Drupal\auditfiles\AuditedRevisions;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Report\BrokenReference;
use Drupal\graph\Report\BrokenReferences;

/**
 * The Missing media report.
 *
 * The report lists the references and embeds in content of media items that do not exist. The entries are the broken
 * references to media in the audited graph (BrokenReferences). The entries are in order of the missing media item id,
 * then the referrer. The filter matches the referrer label, or the id or uuid of the missing media item.
 *
 * A reference is listed only in a counted revision state (AuditedRevisions). For example, only an older revision of a
 * page references a deleted media item. The reference is listed only when Past is counted.
 *
 * The audited graph has broken references only when the graph enables the `missing-entities` feature. Without the
 * feature, the report has no entries.
 *
 * @implements Reports\FileReportInterface<Reports\MissingMedia\MissingMediaCollection>
 *
 * @internal
 */
final readonly class MissingMedia implements Reports\FileReportInterface {

  public function __construct(
    private BrokenReferences $references,
    private AuditedRevisions $revisions,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): MissingMediaCollection {
    return new MissingMediaCollection(
      query: $query,
      count: fn(): int => \count($this->references($query)),
      build: function () use ($query): array {
        $references = $this->references($query);

        return [\count($references), $query->slice($references)];
      },
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'missing' => new TranslatableMarkup('Missing media'),
        'referrer' => new TranslatableMarkup('Referenced by'),
        'field' => new TranslatableMarkup('Field'),
        'relation' => new TranslatableMarkup('Relation'),
        'edit' => new TranslatableMarkup('Edit link'),
      ],
      entries: $this->entries($query),
      row: static fn(BrokenReference $reference): array => [
        'missing' => $reference->missing,
        'referrer' => $reference->referrer !== '' ? Export\ExportLink::of($reference->referrer, $reference->referrerUrl, $reference->referrerGraph) : (string) new TranslatableMarkup('Not viewable'),
        'field' => $reference->field,
        'relation' => $reference->relation,
        'edit' => Export\ExportLink::address($reference->referrerEdit),
      ],
      categorical: ['field', 'relation'],
    );
  }

  /**
   * Finds the broken references to media that match the query filter, in report order.
   *
   * @return list<\Drupal\graph\Report\BrokenReference>
   *   The references.
   */
  private function references(Reports\ReportQuery $query): array {
    $search = $query->search === NULL ? NULL : \mb_strtolower($query->search);

    return \array_filter(
      $this->references->of('media', $this->revisions->all() ? NULL : $this->revisions->states()),
      static fn (BrokenReference $reference): bool => $search === NULL
        || \str_contains(\mb_strtolower($reference->referrer), $search)
        || \str_contains(\mb_strtolower($reference->missing), $search),
    ) |> \array_values(...);
  }

}

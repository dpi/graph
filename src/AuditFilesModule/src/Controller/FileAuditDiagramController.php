<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Controller;

use Drupal\auditfiles\EnabledReports;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Returns the File audit diagram data as JSON.
 *
 * The data has the state and the number of findings of each enabled check, and the number of items in each record
 * (FileReports). The diagram script (auditfiles-file-audit.js) fetches the data, so the File audit page is the same
 * for every request.
 *
 * Every record is counted, and the entries of every check are counted (EntryCollection::count()). No check builds the
 * entries, but the response takes as long as all the counts together. The graph changes without invalidating a cache
 * tag, so the response is never cached.
 *
 * @internal
 */
final class FileAuditDiagramController implements ContainerInjectionInterface {

  public function __construct(
    private readonly Reports\FileReports $reports,
    private readonly EnabledReports $enabledReports,
  ) {
  }

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * Builds the diagram data.
   *
   * The `reports` are keyed by check (AuditReport). Each check has a `state` (`ok`, `failing` or `empty`) and the
   * number of `findings`, which is 0 unless the check is failing. The `counts` are keyed by record (`disk`,
   * `file-entity`, `usage`, `references`, `media`). A count is NULL when the graph cannot be counted.
   */
  public function __invoke(): JsonResponse {
    $counts = $this->reports->counts();

    $reports = [];
    foreach ($this->enabledReports->checks() as $check) {
      [$state, $findings] = $this->reports->state($check, $counts[$check->record()]);
      $reports[$check->value] = ['state' => $state->value, 'findings' => $findings];
    }

    return new JsonResponse(['reports' => $reports, 'counts' => $counts]);
  }

}

<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Controller;

use Drupal\auditfiles\DiagramRequests;
use Drupal\auditfiles\EnabledReports;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\ReportState;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;

/**
 * Returns the File audit diagram data as JSON.
 *
 * @internal
 */
final class FileAuditDiagramController implements ContainerInjectionInterface {

  public function __construct(
    private readonly Reports\FileReports $reports,
    private readonly EnabledReports $enabledReports,
    private readonly DiagramRequests $diagramRequests,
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
   * $asked are the parts of the data to build, separated by commas. Every part is built when $asked is empty.
   */
  public function __invoke(#[MapQueryParameter(name: 'parts')] string $asked = ''): JsonResponse {
    $parts = $this->diagramRequests->parts();
    if ($asked !== '') {
      $parts = \array_intersect($parts, \explode(',', $asked)) |> \array_values(...);
    }

    // The counts of the records whose count part is in the request.
    $counts = [];
    foreach (Reports\FileReports::RECORDS as $record) {
      $part = DiagramRequests::count($record);
      if (\in_array($part, $parts, TRUE)) {
        $counts[$record] = $this->diagramRequests->measure($part, fn(): ?int => $this->reports->count($record));
      }
    }

    $data = ['reports' => []];
    foreach ($this->enabledReports->checks() as $check) {
      if (!\in_array($check->value, $parts, TRUE)) {
        continue;
      }
      // The entries are counted even when the checked record is empty, so the time of the check is the time of a full
      // count.
      [$state, $findings] = $this->diagramRequests->measure($check->value, fn(): array => $this->reports->findings($check));
      // A check is empty when the request has the count of the checked record, and the count is 0 or NULL. Otherwise the
      // diagram script applies the count when the count arrives.
      if (\array_key_exists($check->record(), $counts) && \in_array($counts[$check->record()], [NULL, 0], TRUE)) {
        [$state, $findings] = [ReportState::Empty, 0];
      }
      $data['reports'][$check->value] = ['state' => $state->value, 'findings' => $findings, 'record' => $check->record()];
    }

    if ($counts !== []) {
      $data['counts'] = $counts;
    }

    return new JsonResponse($data);
  }

}

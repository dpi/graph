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
use Symfony\Component\HttpFoundation\Request;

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
   */
  public function __invoke(Request $request): JsonResponse {
    $parts = $this->diagramRequests->parts();
    $asked = $request->query->getString('parts');
    if ($asked !== '') {
      $parts = \array_intersect($parts, \explode(',', $asked)) |> \array_values(...);
    }

    $data = ['reports' => []];
    $counts = NULL;
    if (\in_array(DiagramRequests::COUNTS, $parts, TRUE)) {
      $counts = $this->diagramRequests->measure(DiagramRequests::COUNTS, $this->reports->counts(...));
      $data['counts'] = $counts;
    }

    foreach ($this->enabledReports->checks() as $check) {
      if (!\in_array($check->value, $parts, TRUE)) {
        continue;
      }
      // The entries are counted even when the checked record is empty, so the time of the check is the time of a full
      // count.
      [$state, $findings] = $this->diagramRequests->measure($check->value, fn(): array => $this->reports->findings($check));
      if ($counts !== NULL && \in_array($counts[$check->record()] ?? NULL, [NULL, 0], TRUE)) {
        [$state, $findings] = [ReportState::Empty, 0];
      }
      $data['reports'][$check->value] = ['state' => $state->value, 'findings' => $findings, 'record' => $check->record()];
    }

    return new JsonResponse($data);
  }

}

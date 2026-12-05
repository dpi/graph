<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Controller;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\EnabledReports;
use Drupal\auditfiles\Pinto;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\system\SystemManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds the File audit page.
 *
 * The page has a description of the file audit and a diagram of the reports. Beside the diagram, the File audit menu
 * links are in two panels. The menu has links to the enabled reports only (EnabledReports, AuditReportLinks).
 *
 * The diagram script fetches the diagram data (FileAuditDiagramController), so the page can be cached.
 *
 * @internal
 */
final class FileAuditController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly SystemManager $systemManager,
    private readonly EnabledReports $enabledReports,
  ) {
  }

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(): array {
    $urls = [];
    foreach ($this->enabledReports->checks() as $check) {
      $urls[$check->value] = Url::fromRoute($check->route())->toString();
    }
    $recordUrls = \array_map(static fn(AuditReport $listing): string => Url::fromRoute($listing->route())->toString(), $this->enabledReports->listings());

    [$reports, $records] = $this->panels();

    $audit = new Pinto\FileAudit(
      reports: $reports,
      records: $records,
      urls: $urls,
      recordUrls: $recordUrls,
      diagramUrl: Url::fromRoute('auditfiles.file_audit_diagram')->toString(),
    );
    // Enabling or disabling a report changes the arrows and links.
    $audit->addCacheTags(['config:auditfiles.settings']);

    return $audit();
  }

  /**
   * Builds the File audit menu links in two panels.
   *
   * The Reports panel has the links to checks (AuditReport::isCheck()). The Records panel has every other link.
   *
   * @return array{array<string, mixed>, array<string, mixed>}
   *   The Reports panel, then the Records panel. Each panel is an admin_block, or an empty array when the panel has no
   *   link.
   */
  private function panels(): array {
    $menu = $this->systemManager->getBlockContents();
    $routes = \array_map(static fn(AuditReport $check): string => $check->route(), \array_filter(AuditReport::cases(), static fn(AuditReport $report): bool => $report->isCheck()));

    $links = ['reports' => [], 'records' => []];
    foreach ($menu['#content'] ?? [] as $key => $link) {
      $report = $link['url']->isRouted() && \in_array($link['url']->getRouteName(), $routes, TRUE);
      $links[$report ? 'reports' : 'records'][$key] = $link;
    }

    $titles = ['reports' => $this->t('Reports'), 'records' => $this->t('Records')];
    $panels = [];
    foreach ($links as $panel => $content) {
      $panels[] = $content === [] ? [] : [
        '#theme' => 'admin_block',
        '#block' => [
          'title' => $titles[$panel],
          'content' => [
            '#theme' => 'admin_block_content',
            '#content' => $content,
          ],
        ],
      ];
    }

    return $panels;
  }

}

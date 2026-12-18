<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Dpi\Graph\Node\NodeInterface;
use Dpi\Graph\Source\Remote\RemoteNode;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\HistoryRoutes;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds the Reachability tab of a remote graph node: the history of the URL of the node.
 *
 * @internal
 */
final readonly class GraphNodeHistoryController implements ContainerInjectionInterface {

  public function __construct(
    private Reports\UrlHistoryView $view,
    private Reports\UrlHistories $histories,
    private Reports\EnabledReports $enabled,
    #[Autowire(service: 'current_user')]
    private AccountInterface $currentUser,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  public function access(NodeInterface $subject, AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf($this->reports($subject, $account) !== [])
      ->cachePerPermissions()
      ->setCacheMaxAge(0);
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(NodeInterface $subject): array {
    $hash = $subject instanceof RemoteNode ? $this->histories->hash($subject->resource->url) : NULL;
    $reports = $this->reports($subject, $this->currentUser);
    $page = Url::fromRoute(HistoryRoutes::GRAPH_NODE, ['subject' => $subject->id()->value]);
    $build = [];
    foreach ($reports as $report) {
      $build[$report->value] = $hash === NULL ? NULL : $this->view->build($report, $hash, $page, \count($reports) > 1 ? $report->label() : NULL);
    }

    return \array_filter($build) ?: Reports\UrlHistoryView::untracked();
  }

  /**
   * Gets the enabled reports of the URL of a remote node that the user can access.
   *
   * @phpstan-return list<\Drupal\reachability\Report\ReachabilityReport>
   */
  private function reports(NodeInterface $subject, AccountInterface $account): array {
    $hash = $subject instanceof RemoteNode ? $this->histories->hash($subject->resource->url) : NULL;
    if ($hash === NULL) {
      return [];
    }

    return \array_values(\array_filter(
      $this->histories->reports($hash),
      fn(Reports\ReachabilityReport $report): bool => $this->enabled->has($report) && $account->hasPermission($report->permission()),
    ));
  }

}

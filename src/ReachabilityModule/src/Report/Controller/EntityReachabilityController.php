<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Dpi\Graph\Node;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\Preset;
use Drupal\reachability\Report as Reports;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds the Reachability tab of an entity.
 *
 * @internal
 */
final readonly class EntityReachabilityController implements ContainerInjectionInterface {

  public function __construct(
    private Reports\EntityUrls $urls,
    private Reports\EnabledReports $enabled,
    private GraphEntities $entities,
    private DateFormatterInterface $dateFormatter,
    private TimeInterface $time,
    #[Autowire(service: 'current_user')]
    private AccountInterface $currentUser,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  /**
   * Checks that the user can access an enabled report. The route checks view access to the entity.
   */
  public function access(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf($this->reports($account) !== [])->cachePerPermissions();
  }

  public function title(ContentEntityInterface|ConfigEntityInterface $entity): TranslatableMarkup {
    return new TranslatableMarkup('Reachability of %label', ['%label' => $entity->label() ?? '']);
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(Node\NodeInterface $subject, Preset $preset): array {
    try {
      $urls = $this->urls->for($subject, $preset, $this->reports($this->currentUser));
    }
    catch (\Exception $e) {
      // The graph cannot be read. For example, a graph that was never built has no schema.
      $this->logger->warning('The Reachability tab of @node could not read the graph: @message', [
        '@node' => (string) $subject->id(),
        '@message' => $e->getMessage(),
      ]);

      return [
        '#markup' => '<p>' . new TranslatableMarkup('The graph cannot be read. The error is in the log. If the graph was never built, build the graph with <code>dr graph:seed</code>.') . '</p>',
        // The graph changes without invalidating any cache tag.
        '#cache' => ['max-age' => 0],
      ];
    }

    return Reports\Pinto\EntityReachability::create(
      urls: $urls,
      path: fn(Reports\EntityUrl $url): array => $this->entities->path($url->usage, $subject),
      dateFormatter: $this->dateFormatter,
      now: \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime()),
    )();
  }

  /**
   * Gets the enabled reports the user can access.
   *
   * @phpstan-return list<\Drupal\reachability\Report\ReachabilityReport>
   */
  private function reports(AccountInterface $account): array {
    return \array_values(\array_filter($this->enabled->all(), static fn(Reports\ReachabilityReport $report): bool => $account->hasPermission($report->permission())));
  }

}

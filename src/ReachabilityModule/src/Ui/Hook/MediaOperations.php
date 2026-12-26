<?php

declare(strict_types=1);

namespace Drupal\reachability\Ui\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\media\MediaInterface;
use Drupal\reachability\Routing\HistoryRoutes;

/**
 * Adds the Reachability operation of a media item, to the Reachability tab of the media item.
 *
 * @internal
 */
final class MediaOperations {

  use StringTranslationTrait;

  public function __construct(
    private readonly RouteProviderInterface $routeProvider,
  ) {
  }

  /**
   * Implements hook_entity_operation().
   *
   * @phpstan-return array<string, array<string, mixed>>
   *   The Reachability operation, for a user who can open the tab.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, CacheableMetadata $cacheability): array {
    if (!$entity instanceof MediaInterface || $entity->isNew() || $this->routeProvider->getRoutesByNames([HistoryRoutes::MEDIA]) === []) {
      return [];
    }

    $url = Url::fromRoute(HistoryRoutes::MEDIA, ['media' => $entity->id()]);
    $access = $url->access(NULL, TRUE);
    $cacheability->addCacheableDependency($access);

    // After the Graph operation of the graph module (weight 50), as the tabs.
    return $access->isAllowed() ? ['reachability' => ['title' => $this->t('Reachability'), 'url' => $url, 'weight' => 55]] : [];
  }

}

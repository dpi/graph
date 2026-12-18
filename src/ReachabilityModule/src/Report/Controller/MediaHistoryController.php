<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\media\MediaInterface;
use Drupal\media\Plugin\media\Source\OEmbedInterface;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\HistoryRoutes;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds the Reachability tab of a remote media item: the history of the oEmbed fetches of the URL of the media item.
 *
 * Only a media item of an oEmbed source, such as a remote video, has the tab.
 *
 * @internal
 */
final readonly class MediaHistoryController implements ContainerInjectionInterface {

  public function __construct(
    private Reports\UrlHistoryView $view,
    private Reports\UrlHistories $histories,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  /**
   * Checks that the media item has an oEmbed source.
   */
  public function access(MediaInterface $media): AccessResultInterface {
    return AccessResult::allowedIf($media->getSource() instanceof OEmbedInterface)->addCacheableDependency($media);
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(MediaInterface $media): array {
    $source = $media->getSource()->getSourceFieldValue($media);
    $hash = \is_string($source) ? $this->histories->hash($source) : NULL;
    $page = Url::fromRoute(HistoryRoutes::MEDIA, ['media' => $media->id()]);

    return ($hash === NULL ? NULL : $this->view->build(Reports\ReachabilityReport::Media, $hash, $page)) ?? Reports\UrlHistoryView::untracked();
  }

}

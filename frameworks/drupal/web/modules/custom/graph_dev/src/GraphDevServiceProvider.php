<?php

declare(strict_types=1);

namespace Drupal\graph_dev;

use Dpi\Graph\Source;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\graph_dev\OEmbed\ProviderRepository;
use Drupal\graph_dev\OEmbed\ResourceFetcher;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Replaces the Media oEmbed services with local fixtures.
 *
 * The oEmbed providers and resources come from OEmbed\ProviderRepository and OEmbed\ResourceFetcher. The site build,
 * locally and in CI, makes no request to oembed.com, YouTube or Vimeo.
 */
final class GraphDevServiceProvider extends ServiceProviderBase {

  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('media.oembed.provider_repository')) {
      $container->getDefinition('media.oembed.provider_repository')
        ->setClass(ProviderRepository::class)
        ->setArguments([]);
    }
    if ($container->hasDefinition('media.oembed.resource_fetcher')) {
      $container->getDefinition('media.oembed.resource_fetcher')
        ->setClass(ResourceFetcher::class)
        ->setArguments([
          new Reference('media.oembed.provider_repository'),
          new Reference(Source\Remote\RemoteUrls::class),
        ]);
    }
  }

}

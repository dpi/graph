<?php

declare(strict_types=1);

namespace Drupal\graph_dev;

use Dpi\Graph\Source;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\graph_dev\CkeditorMediaEmbed\Embed;
use Drupal\graph_dev\OEmbed\ProviderRepository;
use Drupal\graph_dev\OEmbed\ResourceFetcher;
use Drupal\graph_dev\UrlEmbed\UrlEmbed;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Replaces the services that fetch embeds with local fixtures.
 *
 * The oEmbed providers and resources of Media come from OEmbed\ProviderRepository and OEmbed\ResourceFetcher. The
 * embeds of URL Embed and CKEditor Media Embed are placeholders (UrlEmbed\UrlEmbed, CkeditorMediaEmbed\Embed). The
 * site build, locally and in CI, makes no request to oembed.com, YouTube, Vimeo, an embed provider or an embedded URL.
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
    if ($container->hasDefinition('url_embed')) {
      $container->getDefinition('url_embed')->setClass(UrlEmbed::class);
    }
    if ($container->hasDefinition('ckeditor_media_embed')) {
      $container->getDefinition('ckeditor_media_embed')->setClass(Embed::class);
    }
  }

}

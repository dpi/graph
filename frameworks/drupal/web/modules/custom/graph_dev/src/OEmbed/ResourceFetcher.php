<?php

declare(strict_types=1);

namespace Drupal\graph_dev\OEmbed;

use Dpi\Graph\Source;
use Drupal\Component\Utility\Html;
use Drupal\media\OEmbed\ProviderRepositoryInterface;
use Drupal\media\OEmbed\Resource;
use Drupal\media\OEmbed\ResourceException;
use Drupal\media\OEmbed\ResourceFetcherInterface;
use Safe\Exceptions\UrlException;
use function Safe\file_get_contents;
use function Safe\parse_url;

/**
 * Makes up oEmbed resources for the dev site remote videos.
 *
 * The resources are built locally instead of fetched, so the build makes no request for resources and needs no real
 * video. A resource is made for a video URL of a provider that RemoteUrls recognises (YouTube, Vimeo):
 * - the title comes from oembed/videos.json by the video node id, or else from the provider name and video id, e.g.
 *   "YouTube video GraphDemo01".
 * - the player is a placeholder.
 * - the resource has no thumbnail, so the media item uses the default thumbnail.
 *
 * The fetched URL is the provider endpoint, with the video URL in the `url` query parameter, as UrlResolver builds
 * the URL.
 */
final readonly class ResourceFetcher implements ResourceFetcherInterface {

  /**
   * The oEmbed provider names, keyed by RemoteUrls provider.
   */
  private const array PROVIDER_NAMES = [
    'youtube' => 'YouTube',
    'vimeo' => 'Vimeo',
  ];

  public function __construct(
    private ProviderRepositoryInterface $providers,
    private Source\Remote\RemoteUrls $urls,
  ) {
  }

  public function fetchResource($url): Resource {
    try {
      $queryString = parse_url($url, \PHP_URL_QUERY);
    }
    catch (UrlException) {
      $queryString = NULL;
    }
    \parse_str((string) $queryString, $query);
    $video = \is_string($query['url'] ?? NULL) ? $this->urls->providerResource($query['url']) : NULL;
    if ($video === NULL) {
      throw new ResourceException('The dev site has no oEmbed resource for the URL.', $url);
    }
    $provider = $this->providers->get(self::PROVIDER_NAMES[$video->provider]);
    $fixture = $this->fixtures()[(string) Source\Remote\RemoteNode::of($video)->id()] ?? [];
    $title = $fixture['title'] ?? \sprintf('%s video %s', $provider->getName(), $video->id);
    $html = \sprintf('<div class="graph-dev-oembed" data-url="%s"><p>%s</p><p>%s video, a placeholder of the dev site</p></div>', Html::escape($video->url), Html::escape($title), Html::escape($provider->getName()));

    return Resource::video($html, 640, 360, $provider, $title, $fixture['author_name'] ?? NULL);
  }

  /**
   * Reads the video fixtures from oembed/videos.json.
   *
   * @return array<string, array{title?: string, author_name?: string}>
   *   the video fixtures keyed by video node id
   */
  private function fixtures(): array {
    return \json_decode(file_get_contents(\dirname(__DIR__, 2) . '/oembed/videos.json'), TRUE, flags: \JSON_THROW_ON_ERROR);
  }

}

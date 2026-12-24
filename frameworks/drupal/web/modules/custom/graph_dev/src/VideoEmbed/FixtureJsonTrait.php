<?php

declare(strict_types=1);

namespace Drupal\graph_dev\VideoEmbed;

use Dpi\Graph\Source;
use function Safe\file_get_contents;

/**
 * Makes up the oEmbed data of a Video Embed Field provider for the dev site videos.
 *
 * The data is built locally instead of downloaded, so rendering a video embed field makes no request to YouTube or
 * Vimeo. The title comes from oembed/videos.json by the video node id, or else from the provider and the video id,
 * such as "youtube video GraphDemo01". The data has no thumbnail.
 */
trait FixtureJsonTrait {

  /**
   * Gets the oEmbed data of the video in the `url` query parameter of an oEmbed endpoint URL.
   *
   * @param string $url
   *   The URL of the oEmbed endpoint, as the provider builds the URL.
   *
   * @return array{title: string, author_name?: string}|null
   *   The data, or NULL when the URL is not of a video that RemoteUrls recognises.
   */
  protected function downloadJsonData($url): ?array {
    \parse_str((string) \parse_url($url, \PHP_URL_QUERY), $query);
    $video = \is_string($query['url'] ?? NULL) ? (new Source\Remote\RemoteUrls())->providerResource($query['url']) : NULL;
    if ($video === NULL) {
      return NULL;
    }
    /** @var array<string, array{title?: string, author_name?: string}> $fixtures */
    $fixtures = \json_decode(file_get_contents(\dirname(__DIR__, 2) . '/oembed/videos.json'), TRUE, flags: \JSON_THROW_ON_ERROR);
    $fixture = $fixtures[(string) Source\Remote\RemoteNode::of($video)->id()] ?? [];

    return ['title' => $fixture['title'] ?? \sprintf('%s video %s', $video->provider, $video->id)] + $fixture;
  }

}

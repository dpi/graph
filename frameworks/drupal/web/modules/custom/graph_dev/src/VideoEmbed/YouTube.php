<?php

declare(strict_types=1);

namespace Drupal\graph_dev\VideoEmbed;

use Drupal\video_embed_field\Plugin\video_embed_field\Provider\YouTube as YouTubeProvider;

/**
 * The YouTube provider of Video Embed Field, with the oEmbed data of the dev site in place of a download.
 */
final class YouTube extends YouTubeProvider {

  use FixtureJsonTrait;

}

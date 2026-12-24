<?php

declare(strict_types=1);

namespace Drupal\graph_dev\VideoEmbed;

use Drupal\video_embed_field\Plugin\video_embed_field\Provider\Vimeo as VimeoProvider;

/**
 * The Vimeo provider of Video Embed Field, with the oEmbed data of the dev site in place of a download.
 */
final class Vimeo extends VimeoProvider {

  use FixtureJsonTrait;

}

<?php

declare(strict_types=1);

namespace Drupal\graph_dev\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\graph_dev\VideoEmbed;

/**
 * Replaces the YouTube and Vimeo providers of Video Embed Field with providers that download nothing.
 *
 * The site build, locally and in CI, makes no request to YouTube or Vimeo for the title of a video.
 */
final class VideoEmbedHooks {

  /**
   * Implements hook_video_embed_field_provider_info_alter().
   *
   * @phpstan-param array<string, array<string, mixed>> $definitions
   */
  #[Hook('video_embed_field_provider_info_alter')]
  public function providerInfoAlter(array &$definitions): void {
    foreach (['youtube' => VideoEmbed\YouTube::class, 'vimeo' => VideoEmbed\Vimeo::class] as $id => $class) {
      if (isset($definitions[$id])) {
        $definitions[$id]['class'] = $class;
      }
    }
  }

}

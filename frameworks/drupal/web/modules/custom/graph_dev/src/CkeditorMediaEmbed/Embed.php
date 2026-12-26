<?php

declare(strict_types=1);

namespace Drupal\graph_dev\CkeditorMediaEmbed;

use Drupal\ckeditor_media_embed\Embed as EmbedBase;
use Drupal\Component\Utility\Html;

/**
 * The CKEditor Media Embed service, with a placeholder of the dev site in place of a request to the embed provider.
 *
 * The site build, locally and in CI, makes no request to the embed provider of the module settings.
 */
final class Embed extends EmbedBase {

  /**
   * Gets a placeholder embed object for a URL.
   *
   * @param string $url
   *   The URL of an `<oembed>` element.
   *
   * @return object{type: string, provider_name: string, html: string}
   *   The embed object, with the properties of an oEmbed response that the module reads.
   */
  public function getEmbedObject($url): object {
    return (object) [
      'type' => 'rich',
      'provider_name' => 'Dev site',
      'html' => \sprintf('<div class="graph-dev-media-embed" data-url="%1$s"><p>%1$s</p><p>An embedded URL, a placeholder of the dev site</p></div>', Html::escape($url)),
    ];
  }

}

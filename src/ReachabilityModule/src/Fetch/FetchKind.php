<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * What a fetch of a URL checks: the page of a link, or the oEmbed response of remote media.
 *
 * Each use of a URL has a fetch state of its own, so a URL that is both a link and remote media is fetched both ways,
 * each once per fetch interval.
 *
 * The value is the `kind` in fetch tables, and is also the individual columns in the URL table.
 *
 * @internal
 */
enum FetchKind: string {

  case Link = 'link';
  case Media = 'media';

  /**
   * Gets the column of the URL table that is 1 for the URLs fetched this way.
   */
  public function column(): string {
    return $this->value;
  }

  /**
   * Gets the start of a log message of a fetch of this kind, such as `oEmbed: ` for media.
   */
  public function logPrefix(): string {
    return match ($this) {
      self::Link => '',
      self::Media => 'oEmbed: ',
    };
  }

}

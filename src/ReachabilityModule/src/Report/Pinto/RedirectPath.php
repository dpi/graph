<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Pinto;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Drupal\reachability\Fetch\FetchRedirects;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;

/**
 * Shows the path of a redirected fetch, one URL per line.
 *
 * The first line is the URL that was fetched, labelled Original. Each redirect before the last is labelled Then, and
 * the final URL is labelled Finally. Each URL is a link.
 *
 * @internal
 */
#[Css('reachability-report.css')]
#[Slots(method: 'create', bindPromotedProperties: TRUE)]
final class RedirectPath {

  use DrupalInvokableSlotsTrait;

  /**
   * @param list<array{label: \Drupal\Core\StringTranslation\TranslatableMarkup, url: string}> $lines
   *   The URLs of the path in the order that the fetch followed them, each with the label of the line.
   */
  private function __construct(
    public readonly array $lines,
  ) {
  }

  /**
   * Creates the path of a redirected fetch.
   *
   * @param string $url
   *   The URL that was fetched.
   * @param \Drupal\reachability\Fetch\FetchRedirects $redirects
   *   The redirects of the fetch, one or more.
   */
  public static function create(string $url, FetchRedirects $redirects): self {
    $urls = [$url, ...$redirects];
    $last = \count($urls) - 1;
    $lines = [];
    foreach ($urls as $index => $line) {
      $lines[] = [
        'label' => match ($index) {
          0 => new TranslatableMarkup('Original'),
          $last => new TranslatableMarkup('Finally'),
          default => new TranslatableMarkup('Then'),
        },
        'url' => $line,
      ];
    }

    return new self(lines: $lines);
  }

}

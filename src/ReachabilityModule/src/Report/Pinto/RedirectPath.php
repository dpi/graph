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
 * the final URL is labelled Finally. Each URL is a link. The line of a redirect has the status of the response that
 * sent the redirect, such as 301, between the label and the URL. A redirect without a recorded status has no status
 * on the line.
 *
 * @internal
 */
#[Css('reachability-report.css')]
#[Slots(method: 'create', bindPromotedProperties: TRUE)]
final class RedirectPath {

  use DrupalInvokableSlotsTrait;

  /**
   * @param list<array{label: \Drupal\Core\StringTranslation\TranslatableMarkup, url: string, status: int<100, 599>|null}> $lines
   *   The URLs of the path in the order that the fetch followed them, each with the label of the line. The status is
   *   the HTTP status code of the response that sent the redirect to the URL, or NULL when the line has no status.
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
    $last = \count($redirects) - 1;
    $lines = [['label' => new TranslatableMarkup('Original'), 'url' => $url, 'status' => NULL]];
    foreach ($redirects as $index => $redirect) {
      $lines[] = [
        'label' => $index === $last ? new TranslatableMarkup('Finally') : new TranslatableMarkup('Then'),
        'url' => $redirect->url,
        'status' => $redirect->status,
      ];
    }

    return new self(lines: $lines);
  }

}

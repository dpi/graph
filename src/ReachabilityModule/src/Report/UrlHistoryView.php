<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\EventSubscriber\MainContentViewSubscriber;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\reachability\Settings\ReachabilitySettings;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds the history of one URL of a report, as the History page, the media tab and the graph node tab show them.
 *
 * @internal
 */
final readonly class UrlHistoryView {

  public function __construct(
    private UrlHistories $histories,
    private DateFormatterInterface $dateFormatter,
    private TimeInterface $time,
    private ReachabilitySettings $settings,
    private RequestStack $requestStack,
  ) {
  }

  /**
   * Builds the history of a URL of a report.
   *
   * @return array<string, mixed>|null
   *   The render array, or NULL when the URL table does not have the URL with the use of the report.
   */
  public function build(ReachabilityReport $report, string $hash, Url $page, ?TranslatableMarkup $heading = NULL): ?array {
    $history = $this->histories->get($hash, $report);
    if ($history === NULL) {
      return NULL;
    }

    $query = $this->requestStack->getCurrentRequest()?->query->all() ?? [];
    [$order, $direction] = HistoryOrder::fromQuery($query);
    $compact = ($query[Pinto\UrlHistoryBlock::COMPACT] ?? NULL) === '1';
    $build = Pinto\UrlHistoryBlock::create(
      history: $history,
      // The refresh and the sort links keep the history compact.
      page: $compact ? Pinto\UrlHistoryBlock::withQuery($page, [Pinto\UrlHistoryBlock::COMPACT => '1']) : $page,
      dateFormatter: $this->dateFormatter,
      now: \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime()),
      interval: $this->settings->fetchInterval(),
      heading: $heading,
      autofocus: $this->inDialog(),
      order: $order,
      direction: $direction,
      compact: $compact,
    )();
    $build['#attached']['library'][] = 'core/drupal.htmx';
    // The history changes without invalidating a cache tag.
    $build['#cache']['max-age'] = 0;

    return $build;
  }

  /**
   * Checks whether the page opens in a dialog, such as the modal of the History button of a report.
   */
  private function inDialog(): bool {
    $format = $this->requestStack->getCurrentRequest()?->query->get(MainContentViewSubscriber::WRAPPER_FORMAT);

    return \in_array($format, ['drupal_modal', 'drupal_dialog', 'drupal_dialog.off_canvas'], TRUE);
  }

  /**
   * Builds the text shown in place of the history of a URL the URL table does not have yet.
   *
   * @phpstan-return array<string, mixed>
   */
  public static function untracked(): array {
    return [
      '#markup' => new TranslatableMarkup('The URL is not tracked yet. The URL is tracked, and then fetched, after the next sync of the URLs.'),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
      '#cache' => ['max-age' => 0],
    ];
  }

}

<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Fetch\FetchKind;

/**
 * A report of the URLs of other sites, one report per use: links or remote media.
 *
 * @internal
 */
enum ReachabilityReport: string {

  case Links = 'links';
  case Media = 'media';

  /**
   * The container parameter of the enabled report keys, in the order of the cases.
   */
  public const ENABLED = 'reachability.reports';

  /**
   * Gets the enabled report keys from the reachability.settings config.
   *
   * @param mixed $settings
   *   The reachability.settings config, as read from a config storage. FALSE or NULL when the storage has no config.
   *
   * @return list<string>
   *   The enabled report keys, in the order of the cases.
   */
  public static function enabledBySettings(mixed $settings): array {
    $chosen = \is_array($settings) && \is_array($settings['reports'] ?? NULL) ? $settings['reports'] : [];
    $enabled = [];
    foreach (self::cases() as $report) {
      $choice = $chosen[$report->value] ?? NULL;
      if (\is_bool($choice) ? $choice : $report->enabledByDefault()) {
        $enabled[] = $report->value;
      }
    }

    return $enabled;
  }

  /**
   * Checks whether the report is enabled when the settings do not choose.
   *
   * The settings do not choose when the report value is NULL or missing.
   */
  public function enabledByDefault(): bool {
    return TRUE;
  }

  /**
   * Gets the column of the URL table that is 1 for the URLs of the report.
   */
  public function column(): string {
    return match ($this) {
      self::Links => 'link',
      self::Media => 'media',
    };
  }

  /**
   * Gets what the fetches of the URLs of the report check, whose last fetch the report shows.
   */
  public function kind(): FetchKind {
    return match ($this) {
      self::Links => FetchKind::Link,
      self::Media => FetchKind::Media,
    };
  }

  /**
   * Gets the route name of the report page.
   *
   * The route name is also the id of the report menu link.
   */
  public function route(): string {
    return 'reachability.' . $this->value;
  }

  /**
   * Gets the permission to view the report and the report export.
   */
  public function permission(): string {
    return 'access reachability ' . $this->value . ' report';
  }

  /**
   * Gets the class of the report page controller.
   *
   * @return class-string<\Drupal\reachability\Report\Controller\ReportControllerBase>
   *   The class, which is also the service id.
   */
  public function controller(): string {
    return match ($this) {
      self::Links => Controller\LinksController::class,
      self::Media => Controller\MediaController::class,
    };
  }

  /**
   * Gets the report label, which is also the title of the report page.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Links => new TranslatableMarkup('Links'),
      self::Media => new TranslatableMarkup('Media'),
    };
  }

  /**
   * Gets the label of the origins of each URL, the header of the column.
   */
  public function originsLabel(): TranslatableMarkup {
    return match ($this) {
      self::Links => new TranslatableMarkup('Linked from'),
      self::Media => new TranslatableMarkup('Media item'),
    };
  }

  /**
   * Gets the header of the column of the count in a report table: what links to the URL, or what uses its media items.
   */
  public function countLabel(): TranslatableMarkup {
    return match ($this) {
      self::Links => new TranslatableMarkup('Linked from'),
      self::Media => new TranslatableMarkup('Used by'),
    };
  }

  /**
   * Gets the report description, which is also the description of the report menu link.
   */
  public function description(): TranslatableMarkup {
    return match ($this) {
      self::Links => new TranslatableMarkup('The URLs of other sites that content links to, such as a link field or a link in text.'),
      self::Media => new TranslatableMarkup('The URLs of other sites that remote media is of, such as a YouTube or Vimeo video or another oEmbed URL.'),
    };
  }

}

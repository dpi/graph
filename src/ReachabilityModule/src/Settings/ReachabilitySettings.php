<?php

declare(strict_types=1);

namespace Drupal\reachability\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;

/**
 * Reads the reachability.settings config.
 *
 * Each setting is read from the config on each use, so a change saved during the request is used.
 *
 * @internal
 */
final readonly class ReachabilitySettings {

  /**
   * The sync interval when the config has no valid interval in seconds.
   */
  public const DEFAULT_SYNC_INTERVAL = 86400;

  /**
   * The fetch interval when the config has no valid interval in seconds.
   */
  public const DEFAULT_FETCH_INTERVAL = 86400;

  /**
   * The host interval when the config has no valid interval in seconds.
   */
  public const DEFAULT_HOST_INTERVAL = 12;

  /**
   * The fetch concurrency when the config has no valid number.
   */
  public const DEFAULT_FETCH_CONCURRENCY = 20;

  /**
   * The fetches kept of each URL when the config has no valid number.
   */
  public const DEFAULT_FETCH_KEEP = 10;

  /**
   * The age a fetch is kept when the config has no valid age, in seconds: 90 days.
   */
  public const DEFAULT_FETCH_MAX_AGE = 7776000;

  public function __construct(
    private ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Checks whether the UI beyond the settings page is enabled, as chosen on the settings page.
   *
   * The reachability.ui parameter overrides the choice (ReachabilityUiPass).
   */
  public function uiEnabled(): bool {
    return $this->config()->get('ui') !== FALSE;
  }

  /**
   * Gets the id of the graph the URLs are read from.
   *
   * Returns NULL when the setting is empty, for the default graph (graph.settings default-graph).
   */
  public function graph(): ?string {
    $id = $this->config()->get('graph');

    return \is_string($id) && $id !== '' ? $id : NULL;
  }

  /**
   * Gets how often the reachability schedule sends a sync of the URLs, in seconds.
   *
   * @phpstan-return int<0, max>
   */
  public function syncInterval(): int {
    $interval = $this->config()->get('sync-interval');

    return \is_int($interval) && $interval >= 0 ? $interval : self::DEFAULT_SYNC_INTERVAL;
  }

  /**
   * Checks whether a sync of every URL is requested after a seed of the checked graph.
   *
   * Enabled when the setting is missing.
   */
  public function syncAfterSeed(): bool {
    return $this->config()->get('sync-after-seed') !== FALSE;
  }

  /**
   * Checks whether the URLs of changed content are synced after the checked graph is updated for the content.
   *
   * Enabled when the setting is missing.
   */
  public function syncAfterChanges(): bool {
    return $this->config()->get('sync-after-changes') !== FALSE;
  }

  /**
   * Gets how often each URL is fetched, in seconds.
   *
   * @return int<0, max>
   *   The interval in seconds, or 0 when fetching is disabled.
   */
  public function fetchInterval(): int {
    return $this->number('fetch-interval', self::DEFAULT_FETCH_INTERVAL);
  }

  /**
   * Gets how long to wait between two fetches from one host, in seconds.
   *
   * @phpstan-return positive-int
   */
  public function hostInterval(): int {
    return \max(1, $this->number('host-interval', self::DEFAULT_HOST_INTERVAL));
  }

  /**
   * Gets how many fetches run at once, at most: the claims of the dispatches that have not run out.
   *
   * @phpstan-return positive-int
   */
  public function fetchConcurrency(): int {
    return \max(1, $this->number('fetch-concurrency', self::DEFAULT_FETCH_CONCURRENCY));
  }

  /**
   * Gets how many fetches of each URL are kept.
   *
   * @return int<0, max>
   *   The number of fetches, or 0 to keep every fetch.
   */
  public function fetchKeep(): int {
    return $this->number('fetch-keep', self::DEFAULT_FETCH_KEEP);
  }

  /**
   * Gets how long a fetch is kept, in seconds.
   *
   * @return int<0, max>
   *   The age in seconds, or 0 to keep a fetch whatever the age.
   */
  public function fetchMaxAge(): int {
    return $this->number('fetch-max-age', self::DEFAULT_FETCH_MAX_AGE);
  }

  /**
   * Gets the revision states in which URLs are recorded.
   *
   * Current is always recorded. When the setting is missing, Current and Future are recorded.
   */
  public function revisions(): Bridge\Revision\RevisionStates {
    $values = $this->config()->get('revisions');
    $states = \is_array($values) ? Bridge\Revision\RevisionStates::fromValues($values) : Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future);

    return $states->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current));
  }

  /**
   * Gets how the label of a Reachability tab shows the status of the last fetch of the URL.
   */
  public function tabStatus(): ReachabilityTabStatus {
    $value = $this->config()->get('tab-status');

    return ReachabilityTabStatus::tryFrom(\is_string($value) ? $value : '') ?? ReachabilityTabStatus::Icon;
  }

  /**
   * Reads a setting that is an integer of zero or more, else $default.
   *
   * @phpstan-param int<0, max> $default
   * @phpstan-return int<0, max>
   */
  private function number(string $key, int $default): int {
    $value = $this->config()->get($key);

    return \is_int($value) && $value >= 0 ? $value : $default;
  }

  private function config(): ImmutableConfig {
    return $this->configFactory->get('reachability.settings');
  }

}

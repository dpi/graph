<?php

declare(strict_types=1);

namespace Drupal\reachability\Plugin\Menu\LocalTask;

use Dpi\Graph\Node\NodeInterface;
use Dpi\Graph\Source\Remote\RemoteNode;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Menu\LocalTaskDefault;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\media\MediaInterface;
use Drupal\reachability\Fetch\FetchState;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Settings\ReachabilityTabStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shows the Reachability tab of a media item or a graph node, with the status of the last fetch of the URL in the label.
 *
 * @internal
 */
final class ReachabilityLocalTask extends LocalTaskDefault implements ContainerFactoryPluginInterface {

  use AutowiredInstanceTrait;

  use StringTranslationTrait;

  /**
   * The fetch state of the latest fetch of the URL, once read: FALSE before it is read.
   */
  protected FetchState|false|null $state = FALSE;

  /**
   * @phpstan-param array<string, mixed> $configuration
   * @phpstan-param string $plugin_id
   * @phpstan-param array<string, mixed> $plugin_definition
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly RouteMatchInterface $routeMatch,
    protected readonly Reports\UrlHistories $histories,
    protected readonly Reports\EnabledReports $enabled,
    #[Autowire(service: 'current_user')]
    protected readonly AccountInterface $currentUser,
    protected readonly ReachabilitySettings $settings,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * @phpstan-param array<string, mixed> $configuration
   * @phpstan-param string $plugin_id
   * @phpstan-param array<string, mixed> $plugin_definition
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return static::createInstanceAutowired($container, $configuration, $plugin_id, $plugin_definition);
  }

  public function getTitle(?Request $request = NULL): string|MarkupInterface {
    $title = parent::getTitle($request);
    $style = $this->settings->tabStatus();
    $state = $style === ReachabilityTabStatus::Off ? NULL : $this->state();
    if ($state === NULL) {
      return $title;
    }

    $status = Reports\FetchStatus::text($state->lastStatus);
    if ($style === ReachabilityTabStatus::Text) {
      return (string) $this->t('@title (@status)', ['@title' => $title, '@status' => $status]);
    }

    $icon = new FormattableMarkup(
      '<span class="reachability-tab-status reachability-tab-status--@tone" title="@label"><span class="visually-hidden">@label</span></span>',
      ['@tone' => Reports\FetchStatus::of($state->lastStatus)->tone(), '@label' => $this->t('Last fetch: @status', ['@status' => $status])],
    );

    return Markup::create(Html::escape($title) . ' ' . $icon);
  }

  /**
   * {@inheritdoc}
   *
   * @return string[]
   *   The cache tags. Saving the settings can change how the label shows the status.
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['config:reachability.settings']);
  }

  public function getCacheMaxAge(): int {
    // Each fetch can change the status.
    return $this->settings->tabStatus() !== ReachabilityTabStatus::Off && $this->state() !== NULL ? 0 : parent::getCacheMaxAge();
  }

  /**
   * Gets the fetch state of the latest fetch of the URL of the page, of the reports the user can access.
   */
  private function state(): ?FetchState {
    if ($this->state !== FALSE) {
      return $this->state;
    }

    $subject = $this->routeMatch->getParameter('subject');
    $media = $this->routeMatch->getParameter('media');
    [$hash, $reports] = match (TRUE) {
      $subject instanceof NodeInterface => [$subject instanceof RemoteNode ? $this->histories->hash($subject->resource->url) : NULL, NULL],
      $media instanceof MediaInterface => [$this->mediaHash($media), [Reports\ReachabilityReport::Media]],
      default => [NULL, NULL],
    };
    if ($hash === NULL) {
      return $this->state = NULL;
    }

    $reports = \array_values(\array_filter(
      $reports ?? $this->histories->reports($hash),
      fn(Reports\ReachabilityReport $report): bool => $this->enabled->has($report) && $this->currentUser->hasPermission($report->permission()),
    ));

    return $this->state = $this->histories->latest($hash, $reports);
  }

  /**
   * Gets the hash of the URL of a media item, or NULL when the source has no URL.
   */
  private function mediaHash(MediaInterface $media): ?string {
    $source = $media->getSource()->getSourceFieldValue($media);

    return \is_string($source) ? $this->histories->hash($source) : NULL;
  }

}

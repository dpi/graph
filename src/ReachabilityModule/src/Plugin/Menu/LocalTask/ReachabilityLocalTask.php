<?php

declare(strict_types=1);

namespace Drupal\reachability\Plugin\Menu\LocalTask;

use Dpi\Graph\Node\NodeInterface;
use Dpi\Graph\Source\Remote\RemoteNode;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Menu\LocalTaskDefault;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\media\MediaInterface;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\EntityNodeConverter;
use Drupal\reachability\Routing\HistoryRoutes;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Settings\ReachabilityTabStatus;
use Drupal\reachability\Ui\Hook\EntityTabs;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shows a Reachability tab, with the status of the last fetch in the label.
 *
 * The tab of a media item or a graph node shows the status of the last fetch of the URL. The tab of an entity shows the
 * worst status of the last fetches of the URLs the entity uses (EntityUrls).
 *
 * @internal
 */
final class ReachabilityLocalTask extends LocalTaskDefault implements ContainerFactoryPluginInterface {

  use AutowiredInstanceTrait;

  use StringTranslationTrait;

  /**
   * The status the label shows, once read: FALSE before it is read, NULL for no status.
   *
   * The status is in an array, as a status of NULL is a URL not fetched yet.
   *
   * @var array{int|null}|false|null
   */
  protected array|false|null $status = FALSE;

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
    protected readonly Reports\EntityUrls $entityUrls,
    protected readonly GraphPresets $presets,
    #[Autowire(service: 'logger.channel.reachability')]
    protected readonly LoggerInterface $logger,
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
    $status = $style === ReachabilityTabStatus::Off ? NULL : $this->status();
    if ($status === NULL) {
      return $title;
    }

    [$code] = $status;
    $text = Reports\FetchStatus::text($code);
    if ($style === ReachabilityTabStatus::Text) {
      return (string) $this->t('@title (@status)', ['@title' => $title, '@status' => $text]);
    }

    $label = $this->entityType() === NULL
      ? $this->t('Last fetch: @status', ['@status' => $text])
      : $this->t('Worst last fetch: @status', ['@status' => $text]);
    $icon = new FormattableMarkup(
      '<span class="reachability-tab-status reachability-tab-status--@tone" title="@label"><span class="visually-hidden">@label</span></span>',
      ['@tone' => Reports\FetchStatus::of($code)->tone(), '@label' => $label],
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
    if ($this->settings->tabStatus() === ReachabilityTabStatus::Off) {
      return parent::getCacheMaxAge();
    }

    // Each fetch can change the status, and a sync or a change of content the URLs of an entity.
    return $this->entityType() !== NULL || $this->status() !== NULL ? 0 : parent::getCacheMaxAge();
  }

  /**
   * Gets the status the label shows, of the reports the user can access.
   *
   * @return array{int|null}|null
   *   The status, or NULL for no status.
   */
  private function status(): ?array {
    if ($this->status !== FALSE) {
      return $this->status;
    }

    $type = $this->entityType();
    $entity = $type === NULL ? NULL : $this->routeMatch->getParameter($type);
    if ($entity instanceof ContentEntityInterface || $entity instanceof ConfigEntityInterface) {
      return $this->status = $this->entityStatus($entity);
    }

    $subject = $this->routeMatch->getParameter('subject');
    $media = $this->routeMatch->getParameter('media');
    [$hash, $reports] = match (TRUE) {
      $type !== NULL => [NULL, NULL],
      $subject instanceof NodeInterface => [$subject instanceof RemoteNode ? $this->histories->hash($subject->resource->url) : NULL, NULL],
      $media instanceof MediaInterface => [$this->mediaHash($media), [Reports\ReachabilityReport::Media]],
      default => [NULL, NULL],
    };
    if ($hash === NULL) {
      return $this->status = NULL;
    }

    $state = $this->histories->latest($hash, $this->accessible($reports ?? $this->histories->reports($hash)));

    return $this->status = $state === NULL ? NULL : [$state->lastStatus];
  }

  /**
   * Gets the worst status of the last fetches of the URLs an entity uses, or NULL when no URL is tracked or the graph
   * cannot be read.
   *
   * @return array{int|null}|null
   *   The status, or NULL for no status.
   */
  private function entityStatus(ContentEntityInterface|ConfigEntityInterface $entity): ?array {
    $reports = $this->accessible(Reports\ReachabilityReport::cases());
    if ($reports === [] || !$this->entityTab($entity)->access($this->currentUser)) {
      return NULL;
    }

    $node = EntityNodeConverter::node($entity);
    try {
      $urls = $this->entityUrls->for($node, $this->presets->for($node), $reports);
    }
    catch (\Exception $e) {
      // The graph cannot be read. For example, a graph that was never built has no schema.
      $this->logger->warning('The status of the Reachability tab of @node could not be read: @message', [
        '@node' => (string) $node->id(),
        '@message' => $e->getMessage(),
      ]);

      return NULL;
    }
    $worst = NULL;
    foreach ($urls as $url) {
      $status = $url->entry->status;
      if ($url->tracked && ($worst === NULL || Reports\FetchStatus::of($status)->severity() > Reports\FetchStatus::of($worst[0])->severity())) {
        $worst = [$status];
      }
    }

    return $worst;
  }

  /**
   * Gets the URL of the Reachability tab of an entity, with the parameters of the Graph route of the entity.
   */
  private function entityTab(ContentEntityInterface|ConfigEntityInterface $entity): Url {
    return Url::fromRoute(HistoryRoutes::entityRoute($entity->getEntityTypeId()), GraphRoutes::entityUrl($entity)->getRouteParameters());
  }

  /**
   * Gets the reports that are enabled and that the user can access.
   *
   * @param list<\Drupal\reachability\Report\ReachabilityReport> $reports
   *   The reports.
   *
   * @return list<\Drupal\reachability\Report\ReachabilityReport>
   *   The reports, in the same order.
   */
  private function accessible(array $reports): array {
    return \array_values(\array_filter(
      $reports,
      fn(Reports\ReachabilityReport $report): bool => $this->enabled->has($report) && $this->currentUser->hasPermission($report->permission()),
    ));
  }

  /**
   * Gets the entity type of the tab of an entity, or NULL for another tab.
   */
  private function entityType(): ?string {
    $id = $this->getPluginId();

    return \str_starts_with($id, EntityTabs::ID_PREFIX) ? \substr($id, \strlen(EntityTabs::ID_PREFIX)) : NULL;
  }

  /**
   * Gets the hash of the URL of a media item, or NULL when the source has no URL.
   */
  private function mediaHash(MediaInterface $media): ?string {
    $source = $media->getSource()->getSourceFieldValue($media);

    return \is_string($source) ? $this->histories->hash($source) : NULL;
  }

}

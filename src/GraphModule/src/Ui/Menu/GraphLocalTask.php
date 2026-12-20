<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Menu;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Menu\LocalTaskDefault;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\GraphTabCounts;
use Drupal\graph\Usage\UsageCounter;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shows the Graph tab of an entity, with counts in the label.
 *
 * @internal
 */
final class GraphLocalTask extends LocalTaskDefault implements ContainerFactoryPluginInterface {

  use AutowiredInstanceTrait;

  use StringTranslationTrait;

  /**
   * The start of the id of each tab. The entity type of the tab follows.
   */
  public const ID_PREFIX = 'graph.entity:';

  /**
   * The counts for the label, once computed.
   *
   * Each count is a label for what is counted, the count, and the direction of its arrow: in, out, or none.
   *
   * @var list<array{\Stringable, int, 'in'|'out'|null}>|null
   */
  protected ?array $numbers = NULL;

  /**
   * Whether the label must not be cached, because the label has counts or the graph could not be read.
   */
  protected bool $uncacheable = FALSE;

  /**
   * Sets up the local task from the page route.
   *
   * $routeMatch is the route of the page, which contains the entity. $entityTypeManager loads the entity when the page
   * route contains only the entity id. $presets chooses the preset of the entity. $counter counts the usage of the
   * entity. $logger logs a graph that cannot be read. $settings decides whether the counts show as badges.
   *
   * @phpstan-param array<string, mixed> $configuration
   * @phpstan-param string $plugin_id
   * @phpstan-param array<string, mixed> $plugin_definition
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly RouteMatchInterface $routeMatch,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly GraphPresets $presets,
    protected readonly UsageCounter $counter,
    #[Autowire(service: 'logger.channel.graph')]
    protected readonly LoggerInterface $logger,
    protected readonly GraphSettings $settings,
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
    $numbers = $this->numbers();
    if ($numbers === []) {
      return $title;
    }
    if (!$this->settings->tabCountBadgesEnabled) {
      return (string) $this->t('Graph (@counts)', ['@counts' => \implode(', ', \array_column($numbers, 1))]);
    }

    $badges = \array_map(static fn (array $number): string => (string) new FormattableMarkup(
      '<span class="graph-tab-count-badge" title="@of"><span class="visually-hidden">@of </span>@arrow@count</span>',
      ['@of' => $number[0], '@count' => $number[1], '@arrow' => self::arrow($number[2])],
    ), $numbers);

    return Markup::create(Html::escape($title) . ' <span class="graph-tab-count-badges">' . \implode(' ', $badges) . '</span>');
  }

  /**
   * {@inheritdoc}
   *
   * @return string[]
   *   The cache tags. Saving a preset can change the counts asked for, and saving the entity can change which preset
   *   applies.
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['config:graph_preset_list'], $this->entity()?->getCacheTags() ?? []);
  }

  public function getCacheMaxAge(): int {
    $this->numbers();

    return $this->uncacheable ? 0 : parent::getCacheMaxAge();
  }

  /**
   * Gets an arrow for a badge, pointing in or out at 45 degrees, or nothing.
   *
   * @param 'in'|'out'|null $direction
   *   The direction of the arrow.
   */
  private static function arrow(?string $direction): string|MarkupInterface {
    if ($direction === NULL) {
      return '';
    }

    return Markup::create('<svg class="graph-tab-count-badge-arrow graph-tab-count-badge-arrow--' . $direction . '" viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M3 9 9 3M4 3h5v5"/></svg>');
  }

  /**
   * Gets the counts for the label, in order.
   *
   * Each count is a label for what is counted, the count, and the direction of its arrow. The list is empty for a label
   * without counts.
   *
   * @return list<array{\Stringable, int, 'in'|'out'|null}>
   *   The counts.
   */
  private function numbers(): array {
    return $this->numbers ??= $this->count();
  }

  /**
   * @return list<array{\Stringable, int, 'in'|'out'|null}>
   *   The counts the preset of the entity asks for, when the user can open the tab.
   */
  private function count(): array {
    $node = $this->node();
    if ($node === NULL || !Url::fromRoute($this->getRouteName(), $this->getRouteParameters($this->routeMatch))->access()) {
      return [];
    }

    try {
      $preset = $this->presets->for($node);
      if ($preset->tabCounts === GraphTabCounts::None) {
        return [];
      }
      $counts = $this->counter->forPreset($node, $preset, Bridge\Revision\Perspective::of());
    }
    catch (\Exception $e) {
      $this->uncacheable = TRUE;
      $this->logger->warning('The counts of the Graph tab of @node could not be read: @message', [
        '@node' => (string) $node->id(),
        '@message' => $e->getMessage(),
      ]);

      return [];
    }

    $this->uncacheable = TRUE;

    return match ($preset->tabCounts) {
      GraphTabCounts::Both => [[$this->t('Used by'), $counts->usedBy, 'in'], [$this->t('Uses'), $counts->uses, 'out']],
      GraphTabCounts::UsedBy => [[$this->t('Used by'), $counts->usedBy, 'in']],
      GraphTabCounts::Uses => [[$this->t('Uses'), $counts->uses, 'out']],
      GraphTabCounts::Total => [[$this->t('Used by and Uses'), \count($counts), NULL]],
    };
  }

  /**
   * Gets the graph node of the page entity.
   */
  private function node(): ?Node\NodeInterface {
    $entity = $this->entity();

    return match (TRUE) {
      $entity instanceof ContentEntityInterface => Bridge\Node\DrupalEntityNode::fromEntity($entity),
      $entity instanceof ConfigEntityInterface => Bridge\Node\DrupalConfigEntityNode::fromEntity($entity),
      default => NULL,
    };
  }

  /**
   * Gets the entity from the page route.
   *
   * The entity has the entity type of the tab. The entity is loaded when the route contains only the entity id.
   */
  private function entity(): ?EntityInterface {
    $type = \substr($this->getPluginId(), \strlen(self::ID_PREFIX));
    $parameter = $this->routeMatch->getParameter($type);

    return match (TRUE) {
      $parameter instanceof EntityInterface => $parameter,
      \is_string($parameter) || \is_int($parameter) => $this->entityTypeManager->getStorage($type)->load($parameter),
      default => NULL,
    };
  }

}

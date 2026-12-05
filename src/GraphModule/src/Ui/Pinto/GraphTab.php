<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Slots\Build;

/**
 * Shows the Graph tab of an entity (graph_tab).
 *
 * The tab shows a map of the nodes around the entity, when enabled, then the nodes that use the entity, and the nodes
 * the entity uses. Each section is in a details element.
 *
 * @internal
 */
#[Css('graph-tab.css')]
final class GraphTab implements RefinableCacheableDependencyInterface {

  use DrupalInvokableSlotsTrait;

  /**
   * @param GraphMap|null $map
   *   The map of the nodes around the entity. NULL when the map is turned off, or the user cannot view the map.
   * @param string|\Stringable $usedByAnchors
   *   The labels of the anchors Used by stops at, or "nothing".
   * @param string|\Stringable $usedByCarriers
   *   The labels of the carriers Used by passes through, or "nothing".
   * @param string|\Stringable $usesAnchors
   *   The labels of the anchors Uses stops at, or "nothing".
   * @param string|\Stringable $usesCarriers
   *   The labels of the carriers Uses passes through, or "nothing".
   * @param bool $usedByDirect
   *   Whether Used by lists only the nodes that reference the entity directly.
   * @param bool $direct
   *   Whether Uses lists only the nodes the entity references directly.
   * @param GraphTabSection $usedBy
   *   The Used by section.
   * @param GraphTabSection $uses
   *   The Uses section.
   * @param array<string, scalar|list<scalar>>|null $props
   *   The node props as stored in the graph, or NULL when the node is not in the graph.
   * @param bool $propertiesEnabled
   *   Whether the tab shows the node props. When disabled, the tab has no Properties table.
   */
  public function __construct(
    public readonly ?GraphMap $map,
    public readonly string|\Stringable $usedByAnchors,
    public readonly string|\Stringable $usedByCarriers,
    public readonly string|\Stringable $usesAnchors,
    public readonly string|\Stringable $usesCarriers,
    public readonly bool $usedByDirect,
    public readonly bool $direct,
    public readonly GraphTabSection $usedBy,
    public readonly GraphTabSection $uses,
    public readonly ?array $props,
    public readonly bool $propertiesEnabled,
  ) {
    // The graph changes without invalidating any cache tag.
    $this->mergeCacheMaxAge(0);
  }

  protected function build(Build $build): Build {
    // The map, with the core htmx integration for soft navigation (GraphMap). Each section is in a details element,
    // which is a render array, so the sections are built here.
    $map = $this->map === NULL ? [] : ($this->map)();
    if ($this->map?->softNavigation) {
      $map['#attached']['library'][] = 'core/drupal.htmx';
    }

    return $build
      ->set('map', $map)
      ->set('usedBy', self::details($this->usedBy))
      ->set('uses', self::details($this->uses))
      ->set('props', $this->propertiesEnabled ? $this->props() : []);
  }

  /**
   * @return array<string, mixed>
   *   The node props, as a key and value table in an open details element. A string is shown as stored in the graph.
   *   Any other value (a number, a boolean, a list) is shown as JSON.
   */
  private function props(): array {
    $props = $this->props ?? [];
    \ksort($props);
    $rows = [];
    foreach ($props as $key => $value) {
      $rows[] = [
        ['data' => ['#prefix' => '<code>', '#plain_text' => $key, '#suffix' => '</code>']],
        ['data' => ['#prefix' => '<code>', '#plain_text' => \is_string($value) ? $value : \json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), '#suffix' => '</code>']],
      ];
    }

    return [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Properties (@count)', ['@count' => \count($rows)]),
      '#open' => TRUE,
      'content' => [
        '#type' => 'table',
        '#header' => [new TranslatableMarkup('Key'), new TranslatableMarkup('Value')],
        '#rows' => $rows,
        '#empty' => $this->props === NULL ? new TranslatableMarkup('The node is not in the graph.') : new TranslatableMarkup('The node has no properties.'),
      ],
    ];
  }

  /**
   * @return array<string, mixed>
   *   A section in an open details element, titled with the section label.
   */
  private static function details(GraphTabSection $section): array {
    return [
      '#type' => 'details',
      '#title' => $section->title,
      '#open' => TRUE,
      'content' => $section(),
    ];
  }

}

<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * Shows one feature on the Features page (graph_feature), as a table row.
 *
 * The row shows the feature id, what the feature finds, and the class and events the feature listens to. Next to
 * those, the row shows what the feature needs and the optional modules the feature works with.
 *
 * @internal
 */
#[Css('graph-feature.css')]
final class GraphFeature {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $id
   *   The feature id, also used as the label.
   * @param string|\Stringable $description
   *   What the feature finds, translated.
   * @param string $class
   *   The feature class, without the namespace.
   * @param list<string> $events
   *   The events the feature listens to, without the namespace.
   * @param list<array{name: string, met: bool}> $needs
   *   The Drupal modules, Composer packages and `ext-` PHP extensions the feature needs, and whether each is enabled or
   *   installed.
   * @param list<array{module: string, package: string, state: 'enabled'|'installed'|'absent', status: string|\Stringable}> $integrations
   *   The optional modules the feature works with. Each has a Composer package, a state (enabled, installed or
   *   neither), and the state as text.
   */
  public function __construct(
    public readonly string $id,
    public readonly string|\Stringable $description,
    public readonly string $class,
    public readonly array $events,
    public readonly array $needs,
    public readonly array $integrations,
  ) {
  }

}

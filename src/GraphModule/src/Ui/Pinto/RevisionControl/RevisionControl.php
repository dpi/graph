<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto\RevisionControl;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * The Past, Current and Future UI control.
 *
 * @internal
 */
#[Css('graph-revision-control.css')]
final class RevisionControl {

  use DrupalInvokableSlotsTrait;

  /**
   * The value of the X-Graph-Map header of the request that swaps the tab in place.
   *
   * GraphMapSoftNavigationSubscriber prepares the response the same as for soft navigation, but the page needs no map.
   */
  public const HEADER_VALUE = 'revision';

  /**
   * @param list<RevisionOption> $options
   *   An option per state that the graph records.
   * @param string|\Stringable $label
   *   The label of the control.
   */
  public function __construct(
    public readonly array $options,
    public readonly string|\Stringable $label,
  ) {
  }

  /**
   * Builds a control, with an option per state the graph records.
   *
   * $recorded are the states that the default graph records. $applicable are the states that apply to the node.
   * $current is the state that the tab shows.
   */
  public static function create(Bridge\Revision\RevisionStates $recorded, Bridge\Revision\RevisionStates $applicable, Bridge\Revision\RevisionState $current, Url $tab, string|\Stringable $label): self {
    $query = $tab->getOption('query');
    $options = [];
    foreach ($recorded as $state) {
      $options[] = RevisionOption::create(
        state: $state,
        url: (clone $tab)->setOption('query', [GraphRevisions::QUERY => $state->value] + (\is_array($query) ? $query : [])),
        current: $state === $current,
        available: $state === $current || $applicable->has($state),
      );
    }

    return new self(
      options: $options,
      label: $label,
    );
  }

}

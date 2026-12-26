<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Props;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Entity\Graph;

/**
 * The revision states that a Graph tab can show.
 */
final readonly class GraphRevisions {

  /**
   * The query parameter that chooses the revision state, on the Graph tab and on the neighborhood endpoint of the map.
   */
  public const QUERY = 'revision';

  public function __construct(
    private ConfigFactoryInterface $configFactory,
    private EntityTypeManagerInterface $entityTypeManager,
    private GraphSourceSettings $sourceSettings,
  ) {
  }

  /**
   * Gets the revision states the default graph records.
   *
   * Gets every state when there is no default graph, because the states that the graph of the tab records are then not
   * known.
   */
  public function defaultGraphStates(): Bridge\Revision\RevisionStates {
    $id = $this->configFactory->get('graph.settings')->get('default-graph');
    $graph = \is_string($id) && $id !== '' ? $this->entityTypeManager->getStorage('graph')->load($id) : NULL;

    if (!$graph instanceof Graph) {
      return Bridge\Revision\RevisionStates::all();
    }

    return ($this->sourceSettings->of($graph, Bridge\Source\EntityGraphSource::class) ?? $this->sourceSettings->default(Bridge\Source\EntityGraphSource::class))->revisions;
  }

  /**
   * Gets the revision state for a value of the query parameter.
   *
   * Gets Current when the value is not a state that the default graph records.
   */
  public function fromQuery(mixed $value): Bridge\Revision\RevisionState {
    $state = \is_string($value) ? Bridge\Revision\RevisionState::tryFrom($value) : NULL;

    return $state !== NULL && $this->defaultGraphStates()->has($state) ? $state : Bridge\Revision\RevisionState::Current;
  }

  /**
   * Gets the revision states that apply to a node, from the props of the node.
   *
   * Each state applies when the entity has a revision in the state (`hasPast`, `hasCurrent`, `hasFuture`). For
   * example, only Future applies to an entity that was never published. Current applies to a node without revision
   * states, such as a file or a URL.
   *
   * The Graph tab adds more states, from the usage of the node. For example, Past applies to an image that only an
   * older revision of a page used.
   */
  public static function nodeStates(?Props\PropsInterface $props): Bridge\Revision\RevisionStates {
    $entity = $props === NULL ? NULL : Bridge\Props\EntityNodeProps::of($props);

    return Bridge\Revision\RevisionStates::of(
      ...$entity?->hasPast === TRUE ? [Bridge\Revision\RevisionState::Past] : [],
      ...$entity?->hasCurrent === FALSE ? [] : [Bridge\Revision\RevisionState::Current],
      ...$entity?->hasFuture === TRUE ? [Bridge\Revision\RevisionState::Future] : [],
    );
  }

  /**
   * Gets the revision state that a Graph tab shows, when $chosen is the state asked for.
   *
   * $applicable are the states that apply to the node. A chosen state that does not apply is replaced by the first
   * state that applies, in the order Current, Future, Past. For example, the tab of an entity that was never
   * published shows Future. Current is shown when no state applies.
   */
  public static function shown(Bridge\Revision\RevisionState $chosen, Bridge\Revision\RevisionStates $applicable): Bridge\Revision\RevisionState {
    $order = [$chosen, Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future, Bridge\Revision\RevisionState::Past];

    return \array_find($order, $applicable->has(...)) ?? Bridge\Revision\RevisionState::Current;
  }

  /**
   * Gets the label of a revision state.
   */
  public static function label(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return match ($state) {
      Bridge\Revision\RevisionState::Past => new TranslatableMarkup('Past'),
      Bridge\Revision\RevisionState::Current => new TranslatableMarkup('Current'),
      Bridge\Revision\RevisionState::Future => new TranslatableMarkup('Future'),
    };
  }

  /**
   * Gets a sentence that describes a revision state.
   */
  public static function description(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return match ($state) {
      Bridge\Revision\RevisionState::Past => new TranslatableMarkup('Older revisions, drafts replaced by newer drafts, and content that was unpublished.'),
      Bridge\Revision\RevisionState::Current => new TranslatableMarkup('The published revision: what the site shows.'),
      Bridge\Revision\RevisionState::Future => new TranslatableMarkup('A revision that the site does not show yet, such as a draft, or content that was never published.'),
    };
  }

  /**
   * Gets a sentence that says why a revision state does not apply to a node.
   */
  public static function unavailable(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return match ($state) {
      Bridge\Revision\RevisionState::Past => new TranslatableMarkup('There are no past revisions, and no past revision uses this.'),
      Bridge\Revision\RevisionState::Current => new TranslatableMarkup('This is not published, and no current revision uses this.'),
      Bridge\Revision\RevisionState::Future => new TranslatableMarkup('There are no future revisions, and no future revision uses this.'),
    };
  }

}

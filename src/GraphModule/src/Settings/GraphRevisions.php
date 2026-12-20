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

    return ($graph instanceof Graph ? $graph->entitySettings() : Bridge\Source\EntitySettings::of(Bridge\Revision\RevisionStates::all()))->revisions;
  }

  /**
   * Gets the revision state for a value of the query parameter.
   *
   * Gets the default revision when the value is not a state that the default graph records.
   */
  public function fromQuery(mixed $value): Bridge\Revision\RevisionState {
    $state = \is_string($value) ? Bridge\Revision\RevisionState::tryFrom($value) : NULL;

    return $state !== NULL && $this->defaultGraphStates()->has($state) ? $state : Bridge\Revision\RevisionState::Default;
  }

  /**
   * Gets the revision states that apply to a node, from the props of the node.
   *
   * Current always applies. Past applies when the entity has past revisions (`hasPast`). Latest applies when the
   * entity has a draft newer than the default revision (`hasForward`). Without such a draft, Latest would show the same
   * as Current. A node that is not a revisionable entity has Current only.
   *
   * The Graph tab adds more states, from the usage of the node. For example, Past applies to an image that only an
   * older revision of a page used.
   */
  public static function nodeStates(?Props\PropsInterface $props): Bridge\Revision\RevisionStates {
    $entity = $props === NULL ? NULL : Bridge\Props\EntityNodeProps::of($props);

    return Bridge\Revision\RevisionStates::of(
      Bridge\Revision\RevisionState::Default,
      ...$entity?->hasPast === TRUE ? [Bridge\Revision\RevisionState::Past] : [],
      ...$entity?->hasForward === TRUE ? [Bridge\Revision\RevisionState::Latest] : [],
    );
  }

  /**
   * Gets the label of a revision state.
   */
  public static function label(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return match ($state) {
      Bridge\Revision\RevisionState::Past => new TranslatableMarkup('Past'),
      Bridge\Revision\RevisionState::Default => new TranslatableMarkup('Current'),
      Bridge\Revision\RevisionState::Latest => new TranslatableMarkup('Latest'),
    };
  }

  /**
   * Gets a sentence that describes a revision state.
   */
  public static function description(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return match ($state) {
      Bridge\Revision\RevisionState::Past => new TranslatableMarkup('Older revisions, and drafts replaced by newer drafts.'),
      Bridge\Revision\RevisionState::Default => new TranslatableMarkup('The default revision: what the site shows.'),
      Bridge\Revision\RevisionState::Latest => new TranslatableMarkup('The newest revision, such as a draft not yet published. The same as Current when there is no newer draft.'),
    };
  }

  /**
   * Gets a sentence that says why a revision state does not apply to a node.
   */
  public static function unavailable(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return match ($state) {
      Bridge\Revision\RevisionState::Past => new TranslatableMarkup('There are no past revisions, and no past revision uses this.'),
      Bridge\Revision\RevisionState::Default => new TranslatableMarkup('There is no current revision.'),
      Bridge\Revision\RevisionState::Latest => new TranslatableMarkup('No draft newer than the current revision changes this.'),
    };
  }

}

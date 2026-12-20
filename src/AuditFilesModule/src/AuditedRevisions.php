<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Drupal\auditfiles\Settings\AuditfilesSettings;

/**
 * Applies the counted revision states to the references that the reports read.
 *
 * The counted states are the revision states that the settings choose (AuditfilesSettings::$revisions): Past, Current
 * and Future. A reference counts when a revision in a counted state contains the reference. For example, an older
 * revision of a page references a file, and the current revision does not. The file is referenced only when Past is
 * counted.
 *
 * The states of an edge are read from the edge props (RevisionStates::fromEdge()). Future is a draft newer than the
 * current revision. An edge that no revision contains, such as a usage edge, is current.
 *
 * @internal
 */
final readonly class AuditedRevisions {

  public function __construct(
    private AuditfilesSettings $settings,
  ) {
  }

  /**
   * Gets the counted states.
   */
  public function states(): Bridge\Revision\RevisionStates {
    return $this->settings->revisions;
  }

  /**
   * Checks whether every state is counted.
   *
   * Every edge then counts, whatever the states of the edge.
   */
  public function all(): bool {
    return \count($this->states()) === \count(Bridge\Revision\RevisionState::cases());
  }

  /**
   * Builds the tests that a node has no counted edge to the node that meets the conditions.
   *
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions of the edge, such as FileNodes::reference().
   *
   * @return list<\Dpi\Graph\Filter\EdgeExists>
   *   The tests. A node has no such edge when the node passes every test.
   */
  public function noEdgeIn(array $conditions = []): array {
    return \array_map(
      static fn(array $counted): Filter\EdgeExists => Filter\EdgeExists::noneIn([...$conditions, ...$counted]),
      $this->states()->edgeAlternatives(),
    );
  }

  /**
   * Builds the tests that a node has a counted edge to the node that meets the conditions.
   *
   * A store filter cannot match one test or another. So the nodes are read once for each test, and a node with edges
   * in two states is read twice.
   *
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions of the edge, such as FileNodes::reference().
   *
   * @return list<\Dpi\Graph\Filter\EdgeExists>
   *   The tests. A node has such an edge when the node passes at least one test.
   */
  public function edgeIn(array $conditions = []): array {
    return \array_map(
      static fn(array $counted): Filter\EdgeExists => Filter\EdgeExists::in([...$conditions, ...$counted]),
      $this->states()->edgeAlternatives(),
    );
  }

  /**
   * Checks whether an edge counts, from the edge props.
   */
  public function counts(Props\PropsInterface $edge): bool {
    return $this->all() || !Bridge\Revision\RevisionStates::fromEdge($edge)->intersect($this->states())->isEmpty();
  }

  /**
   * Checks whether one reference of an edge counts, from the entry of the reference in the edge `references`.
   *
   * An entry ends with the revision states that contain the reference, such as `reference:field_file:en:past+default`.
   * The entry does not say whether a draft is newer than the current revision. So a reference in the default revision
   * is current, and a reference only in the latest revision is future.
   */
  public function countsReference(string $reference): bool {
    if ($this->all()) {
      return TRUE;
    }
    $states = self::referenceStates($reference);
    if ($states->has(Bridge\Revision\RevisionState::Default)) {
      $states = $states->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Default));
    }

    return !$states->intersect($this->states())->isEmpty();
  }

  /**
   * Gets the revision states that an entry of the edge `references` names.
   *
   * For example, the states of `reference:field_file:en:past+default` are past and default.
   */
  public static function referenceStates(string $reference): Bridge\Revision\RevisionStates {
    $at = \strrpos($reference, ':');

    return Bridge\Revision\RevisionStates::fromValues(\explode('+', $at === FALSE ? '' : \substr($reference, $at + 1)));
  }

  /**
   * Gets the perspectives of the searches that find what uses a file.
   *
   * A search follows the edges of one perspective. So the search runs once for each counted state: Current, then
   * Future, then Past. When every state is counted, the search runs once and follows every edge.
   *
   * @return list<\Dpi\Graph\Bridge\Drupal\Revision\Perspective|null>
   *   The perspectives. NULL follows every edge.
   */
  public function perspectives(): array {
    if ($this->all()) {
      return [NULL];
    }
    $states = $this->states();
    $ordered = [
      Bridge\Revision\RevisionState::Default,
      Bridge\Revision\RevisionState::Latest,
      Bridge\Revision\RevisionState::Past,
    ];

    return \array_map(
      static fn(Bridge\Revision\RevisionState $state): Bridge\Revision\Perspective => Bridge\Revision\Perspective::of($state),
      \array_filter($ordered, $states->has(...)) |> \array_values(...),
    );
  }

}

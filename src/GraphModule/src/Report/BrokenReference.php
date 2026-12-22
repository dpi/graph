<?php

declare(strict_types=1);

namespace Drupal\graph\Report;

use Drupal\Core\Url;

/**
 * Stores a reference or embed of an entity that does not exist.
 *
 * BrokenReferences lists these. The broken reference is an edge into the node of the missing entity.
 *
 * @todo consider removal or move to auditfiles.
 * @internal
 */
final readonly class BrokenReference {

  /**
   * @param string $entityTypeId
   *   The entity type of the missing entity.
   * @param string $missing
   *   The id of the missing entity, or the uuid when the reference names the entity by uuid.
   * @param bool $byUuid
   *   Whether the reference names the missing entity by uuid, as an embed in text does.
   * @param string $referrer
   *   The node that references the missing entity, with the same label as on the Graph tab. Empty when the user
   *   cannot view the referrer.
   * @param \Drupal\Core\Url|null $referrerUrl
   *   The page of the referrer. NULL when the referrer has no page, or the user cannot view the referrer.
   * @param \Drupal\Core\Url|null $referrerEdit
   *   The edit form of the referrer. NULL when the referrer has no edit form, or the user cannot update the referrer.
   * @param \Drupal\Core\Url|null $referrerGraph
   *   The graph page of the referrer (graph.node). NULL when there is no graph page for the referrer.
   * @param string $relation
   *   How the referrer references the missing entity: the edge `relation` (Relation), such as `reference` or `embed`.
   * @param string|null $field
   *   The field of the referrer that contains the reference. NULL for a reference outside a field.
   */
  public function __construct(
    public string $entityTypeId,
    public string $missing,
    public bool $byUuid,
    public string $referrer,
    public ?Url $referrerUrl,
    public ?Url $referrerEdit,
    public ?Url $referrerGraph,
    public string $relation,
    public ?string $field,
  ) {
  }

}

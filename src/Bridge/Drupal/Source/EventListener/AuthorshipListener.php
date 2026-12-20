<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The `authorship` feature: links entities to the users who made revisions.
 *
 * There is an edge from each entity to the users who made the entity revisions
 * (`revision_user`), in each language: `created-by`, `last-modified-by` and
 * `revised-by`.
 *
 * The history of a chunk is one query, on ChunkCollectedEvent. The feature is
 * disabled unless enabled. A long history is a large query, and the user of a
 * busy editor would have an edge to most of the site.
 */
#[AsEntityGraphListener(
    description: 'Links each entity to the users who created it, last changed it and made each of its revisions, in each language, as recorded in its revision history.',
    enabledByDefault: false,
)]
final class AuthorshipListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'authorship';

    public function __construct(
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    #[AsEventListener]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        if (null === $this->ids->revisionMetadataKey($entity->getEntityTypeId(), 'revision_user')) {
            return;
        }
        $id = $entity->id();
        $revisionId = $entity->getRevisionId();
        if (null === $id || null === $revisionId) {
            return;
        }

        $languages = [];
        foreach ($event->translations(true) as $langcode => $translation) {
            $languages[$langcode] = $translation->language()->getId();
        }
        $event->load->defer(new Bridge\Source\Load\AuthoredRevision(
            from: $event->from,
            id: $id,
            revisionId: $revisionId,
            languages: $languages,
            default: $event->default,
            latest: array_filter(array_keys($languages), $event->latestIn(...)) |> array_values(...),
            past: $event->past,
            forward: array_filter(array_keys($languages), $event->forwardIn(...)) |> array_values(...),
        ));
    }

    /**
     * Adds the edges of each revision collected in the chunk.
     *
     * The history of every entity of the chunk is read in one query.
     */
    #[AsEventListener]
    public function addAuthors(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        $revisions = $event->load->takeDeferred(Bridge\Source\Load\AuthoredRevision::class);
        $userKey = $this->ids->revisionMetadataKey($event->entityTypeId, 'revision_user');
        if ([] === $revisions || null === $userKey) {
            return;
        }

        $history = $this->history(
            entityTypeId: $event->entityTypeId,
            userKey: $userKey,
            ids: array_map(static fn (Bridge\Source\Load\AuthoredRevision $revision): int|string => $revision->id, $revisions)
                |> array_unique(...)
                |> array_values(...),
        );

        foreach ($revisions as $revision) {
            foreach ($revision->languages as $langcode => $translation) {
                // User IDs in revision order, up to the collected revision. The
                // first user made the translation, and the last user made the
                // latest change.
                $createdBy = $lastModifiedBy = null;
                /** @var Id\IdSet<Id\NodeId> $revisedBy */
                $revisedBy = new Id\IdSet();
                foreach ($history[(string) $revision->id] ?? [] as [$revisionId, $in, $userId]) {
                    if ($revisionId <= (int) $revision->revisionId && (null === $in || $in === $translation)) {
                        $user = Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('user', $userId));
                        $createdBy ??= $user;
                        $lastModifiedBy = $user;
                        $revisedBy->add($user);
                    }
                }
                if (null === $createdBy || null === $lastModifiedBy) {
                    continue;
                }

                $add = static function (Id\NodeId $user, string $relation) use ($event, $revision, $langcode): void {
                    $event->load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                        from: $revision->from,
                        to: $user,
                        relation: $relation,
                        field: null,
                        langcode: $langcode,
                        default: $revision->default,
                        latest: in_array($langcode, $revision->latest, true),
                        past: $revision->past,
                        forward: in_array($langcode, $revision->forward, true),
                    ));
                };
                $add($createdBy, Bridge\Source\Edge\Relation::CREATED_BY);
                $add($lastModifiedBy, Bridge\Source\Edge\Relation::LAST_MODIFIED_BY);
                foreach ($revisedBy as $user) {
                    $add($user, Bridge\Source\Edge\Relation::REVISED_BY);
                }
            }
        }
    }

    /**
     * Reads the revisions of these entities that changed a translation, in
     * revision order, by entity id.
     *
     * Each revision has the revision id, the translation that the revision
     * changed, and the revision user. The translation is null for every
     * revision when the entity type records neither the language nor what a
     * revision changed.
     *
     * A revision without a user, or by the anonymous user, is skipped.
     *
     * @param list<int|string> $ids
     *
     * @return array<string, list<array{0: int, 1: string|null, 2: int}>>
     */
    private function history(string $entityTypeId, string $userKey, array $ids): array
    {
        $idKey = $this->ids->key($entityTypeId, 'id');
        $revisionKey = $this->ids->key($entityTypeId, 'revision');

        $query = $this->ids->aggregateQuery($entityTypeId)->allRevisions()
            ->condition($idKey, $ids, 'IN')
            ->groupBy($idKey)
            ->groupBy($revisionKey)
            ->groupBy($userKey);
        $byLanguage = $this->ids->hasKey($entityTypeId, 'langcode') && $this->ids->hasKey($entityTypeId, 'revision_translation_affected');
        $langcodeKey = $byLanguage ? $this->ids->key($entityTypeId, 'langcode') : null;
        if (null !== $langcodeKey) {
            $query->condition($this->ids->key($entityTypeId, 'revision_translation_affected'), 1)->groupBy($langcodeKey);
        }

        $history = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            $revisionId = $row[$revisionKey] ?? null;
            $user = $row[$userKey] ?? null;
            $langcode = null !== $langcodeKey ? $row[$langcodeKey] ?? null : null;
            if ((is_int($id) || is_string($id)) && is_numeric($revisionId) && is_numeric($user) && (int) $user > 0) {
                $history[(string) $id][] = [(int) $revisionId, is_string($langcode) ? $langcode : null, (int) $user];
            }
        }
        foreach ($history as &$revisions) {
            usort($revisions, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        }

        return $history;
    }
}

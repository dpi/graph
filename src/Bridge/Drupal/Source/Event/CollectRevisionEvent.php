<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Drupal\Core\Entity\ContentEntityInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched for one loaded revision of an entity.
 *
 * Listeners add the edges of the revision, and the other nodes that those edges
 * lead to.
 *
 * The event is dispatched once for each revision of an entity that is in a
 * revision state the graph records (EntitySettings). That is the default
 * revision, the latest revision when it is a forward revision, and each past
 * revision. So a listener may run several times for one entity. Each edge
 * added here gets the revision states of the revision ($past, $default and
 * $latest).
 *
 * Each translation has a latest revision, so a revision may be latest in some
 * languages only (ResolvedRevision). An edge is latest when the revision is
 * latest in the language of the edge (latestIn()). Nothing is added for a
 * language in which the revision has no state (in()).
 *
 * A revision of an embedded entity, such as a paragraph, gets the states of
 * the host revisions that reference the revision (RevisionResolver). For
 * example, a paragraph revision that only an older host revision references
 * is past, although the paragraph may have no newer revision.
 *
 * A listener can name a revision of another entity that the revision owns
 * (ownRevision()), such as an inline block in a layout.
 *
 * A lookup better done once for the whole chunk, such as an id by uuid, is
 * deferred (EntityGraphLoad::defer()) and done on ChunkCollectedEvent.
 */
final class CollectRevisionEvent extends Event
{
    /**
     * @var list<Bridge\Html\LinkedHtml>
     *   the HTML that the entity renders, as added (addRenderedHtml())
     */
    private array $rendered = [];

    /**
     * Whether the revision is default.
     *
     * For an embedded entity, the revision is default when the default
     * revision of the host references the revision.
     */
    public readonly bool $default;

    /**
     * Whether the revision is latest in one or more languages (latestIn()).
     */
    public readonly bool $latest;

    /**
     * Whether the revision is past.
     */
    public readonly bool $past;

    /**
     * @param ContentEntityInterface $entity
     *   the revision
     * @param Id\NodeId $from
     *   the entity node id, the same for every revision of the entity
     * @param Bridge\Revision\ResolvedRevision $in
     *   the revision states of the revision
     */
    public function __construct(
        public readonly Bridge\Source\Load\EntityGraphLoad $load,
        public readonly ContentEntityInterface $entity,
        public readonly Id\NodeId $from,
        private readonly Bridge\Revision\ResolvedRevision $in,
    ) {
        $this->default = $in->has(Bridge\Revision\RevisionState::Default);
        $this->latest = $in->has(Bridge\Revision\RevisionState::Latest);
        $this->past = $in->has(Bridge\Revision\RevisionState::Past);
    }

    /**
     * Checks whether the revision has a revision state in a language.
     *
     * For example, a revision that is only the latest French revision has no
     * state in English.
     *
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function in(string $langcode): bool
    {
        return $this->default || $this->past || $this->latestIn($langcode);
    }

    /**
     * Checks whether the revision is latest in a language.
     *
     * A language without a translation uses the source language.
     *
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function latestIn(string $langcode): bool
    {
        return $this->in->latestIn($this->reads($langcode));
    }

    /**
     * Checks whether the revision is forward in a language.
     *
     * A forward revision is latest, and newer than the default revision.
     *
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function forwardIn(string $langcode): bool
    {
        return $this->in->forwardIn($this->reads($langcode));
    }

    /**
     * Adds an edge from this entity, in this revision.
     *
     * When $followed is false, the edge is in no revision. No search follows
     * the edge.
     *
     * @param Id\NodeId $to
     *   the node that the edge leads to
     * @param string $relation
     *   what the edge means, such as Relation::REFERENCE
     * @param string|null $field
     *   the field of the entity that contains the reference, or null for an
     *   edge that no field contains
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     * @param array<string, string> $props
     *   more edge props (DrupalEntityReferenceEdge::$props)
     */
    public function addEdge(Id\NodeId $to, string $relation, ?string $field, string $langcode, bool $followed = true, array $props = []): void
    {
        if (!$this->in($langcode)) {
            return;
        }
        $this->load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $this->from,
            to: $to,
            relation: $relation,
            field: $field,
            langcode: $langcode,
            default: $followed && $this->default,
            latest: $followed && $this->latestIn($langcode),
            props: $props,
            past: $followed && $this->past,
            forward: $followed && $this->forwardIn($langcode),
        ));
    }

    /**
     * Adds an edge between two other nodes that this entity leads to, in this
     * revision.
     *
     * For example, from the source URL of a redirect to the redirect target.
     * When $followed is false, the edge is in no revision. No search follows
     * the edge.
     *
     * The edge is derived from this entity.
     *
     * @param string $relation
     *   what the edge means, such as Relation::REDIRECT
     * @param string|null $field
     *   the field of $from that contains the reference, or null for an edge
     *   that no field contains
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function addEdgeBetween(Id\NodeId $from, Id\NodeId $to, string $relation, ?string $field, string $langcode, bool $followed = true): void
    {
        if (!$this->in($langcode)) {
            return;
        }
        $this->load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $from,
            to: $to,
            relation: $relation,
            field: $field,
            langcode: $langcode,
            default: $followed && $this->default,
            latest: $followed && $this->latestIn($langcode),
            origin: $this->from,
            past: $followed && $this->past,
            forward: $followed && $this->forwardIn($langcode),
        ));
    }

    /**
     * Adds a node that is not an entity.
     *
     * The node is yielded once, however many revisions or entities lead to the
     * node. The node is derived from this entity, and from each other entity
     * that leads to the node.
     */
    public function addNode(Node\NodeInterface $node, Props\NodePropsInterface $props): void
    {
        $this->load->addNode($node, $props, $this->from);
    }

    /**
     * Names a revision of another entity that this revision owns.
     *
     * An owned revision belongs to this revision, such as the revision of an
     * inline block that a layout contains. The source collects the owned
     * revision after the chunk, with the revision states of this revision.
     * This entity is the origin of what the owned entity leads to.
     *
     * A listener to ChunkLoadedEvent names the owned entity in the chunk of
     * the owned entity, so the owned entity is not collected twice.
     *
     * @param string $entityTypeId
     *   the entity type of the owned revision, such as `block_content`
     */
    public function ownRevision(string $entityTypeId, int|string $revisionId): void
    {
        $this->load->defer(new Bridge\Source\Load\OwnedRevision(
            entityTypeId: $entityTypeId,
            revisionId: $revisionId,
            owner: $this->from,
            in: $this->in,
        ));
    }

    /**
     * Adds a link from this entity to the normalised node the link leads to.
     *
     * The normalised node is a URL of the site, the front page, or something on
     * another site. The link is an edge from this entity to the normalised
     * node.
     *
     * A link to another site may be written differently from the normalised
     * node URL. For example, `https://www.example.com/foo#abc` for
     * `https://www.example.com/foo`. Then the link is also a node as written (a
     * VerbatimLinkNode). The verbatim node has an edge from this entity, and an
     * edge on to the normalised node (`relation` Relation::NORMALISED). For
     * now, links to this site have no verbatim node.
     *
     * @param string $link
     *   the link as written, such as the uri of a link field, or an `href`
     * @param Node\LinkTargetInterface $to
     *   the normalised node
     * @param Props\NodePropsInterface $toProps
     *   the props of the normalised node
     * @param string $relation
     *   what the edges to the link mean, such as Relation::LINK for a link
     *   field, or Relation::PAGE_LINK for a link in the entity page
     * @param string|null $field
     *   the field of the entity that contains the link, or null for a link that
     *   no field contains
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     * @param array<string, string> $props
     *   more edge props (DrupalEntityReferenceEdge::$props)
     */
    public function addLink(string $link, Node\LinkTargetInterface $to, Props\NodePropsInterface $toProps, string $relation, ?string $field, string $langcode, bool $followed = true, array $props = []): void
    {
        if (!$this->in($langcode)) {
            return;
        }
        $this->addNode($to, $toProps);
        $this->addEdge(
            to: $to->id(),
            relation: $relation,
            field: $field,
            langcode: $langcode,
            followed: $followed,
            props: $props,
        );
        if (!$to instanceof Source\Remote\RemoteNode || $link === $to->resource->url) {
            return;
        }

        $verbatim = new Bridge\Node\VerbatimLinkNode($link);
        $this->addNode($verbatim, $verbatim->props());
        $this->addEdge(
            to: $verbatim->id(),
            relation: $relation,
            field: $field,
            langcode: $langcode,
            followed: $followed,
            props: $props,
        );
        $this->addEdgeBetween(
            from: $verbatim->id(),
            to: $to->id(),
            relation: Bridge\Source\Edge\Relation::NORMALISED,
            field: null,
            langcode: $langcode,
            followed: $followed,
        );
    }

    /**
     * Gets the entity as each language reads a field.
     *
     * For a translatable field, gets one entity per language: the translation
     * that Drupal would render, or the source where there is no translation.
     * For a field that is not translatable, gets the entity once, for every
     * language. A language in which the revision has no state is skipped
     * (in()).
     *
     * @return \Generator<string, ContentEntityInterface>
     *   langcode, or EdgeSet::LANGCODE_ALL => the translation
     */
    public function translations(bool $translatable): \Generator
    {
        $languages = $this->load->languages;
        $source = $this->entity->getUntranslated();
        if (!$translatable || !$this->entity->isTranslatable() || [] === $languages) {
            if ($this->in(Bridge\Source\Edge\EdgeSet::LANGCODE_ALL)) {
                yield Bridge\Source\Edge\EdgeSet::LANGCODE_ALL => $source;
            }

            return;
        }

        foreach ($languages as $langcode) {
            if ($this->in($langcode)) {
                yield $langcode => $this->entity->hasTranslation($langcode) ? $this->entity->getTranslation($langcode) : $source;
            }
        }
    }

    /**
     * Gets the language that is read for a language.
     *
     * That is the language itself, or the source language when the entity has
     * no translation in the language.
     */
    private function reads(string $langcode): string
    {
        return Bridge\Source\Edge\EdgeSet::LANGCODE_ALL === $langcode || $this->entity->hasTranslation($langcode)
            ? $langcode
            : $this->entity->getUntranslated()->language()->getId();
    }

    /**
     * Gets the HTML of each formatted text field of the entity, as written.
     *
     * The fields come from ReferenceMap::textFields(). The HTML is read in each
     * language that reads the field (translations()). The embeds are read from
     * this HTML.
     *
     * @return \Generator<int, Bridge\Html\FieldHtml>
     */
    #[\NoDiscard]
    public function textHtml(Bridge\Field\ReferenceMap $references): \Generator
    {
        return $this->fieldHtml($references, null);
    }

    /**
     * Adds HTML that the entity renders, such as the entity page or a view
     * mode.
     *
     * The link listeners read the links of this HTML (linkedHtml()), as for the
     * HTML of a formatted text field. Add the HTML at a priority above 200, before
     * the link listeners run.
     *
     * @param string $relation
     *   what the edges to the HTML links mean, such as Relation::PAGE_LINK
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     * @param array<string, string> $props
     *   more edge props (DrupalEntityReferenceEdge::$props), such as the
     *   `viewMode`
     */
    public function addRenderedHtml(string $relation, string $langcode, string $html, array $props = []): void
    {
        $this->rendered[] = new Bridge\Html\LinkedHtml($relation, null, $langcode, $html, $props);
    }

    /**
     * Gets the HTML that the link listeners read the links of.
     *
     * First the text format output of each formatted text field
     * (Relation::LINK, with the field name as `field`). Then the HTML that the
     * entity renders, as added (addRenderedHtml()).
     *
     * @return \Generator<int, Bridge\Html\LinkedHtml>
     */
    public function linkedHtml(Bridge\Field\ReferenceMap $references, Bridge\Html\FormattedText $formatted): \Generator
    {
        foreach ($this->fieldHtml($references, $formatted) as $text) {
            yield new Bridge\Html\LinkedHtml(Bridge\Source\Edge\Relation::LINK, $text->field->name, $text->langcode, $text->html);
        }
        yield from $this->rendered;
    }

    /**
     * Gets the HTML of each formatted text field of the entity.
     *
     * Without $formatted, the HTML is as written. With $formatted, the HTML is
     * the text format output.
     *
     * @return \Generator<int, Bridge\Html\FieldHtml>
     */
    private function fieldHtml(Bridge\Field\ReferenceMap $references, ?Bridge\Html\FormattedText $formatted): \Generator
    {
        foreach ($references->textFields($this->entity->getEntityTypeId(), $this->entity->bundle()) as $field) {
            foreach ($this->translations($field->translatable) as $langcode => $translation) {
                foreach (null === $formatted ? $field->html($translation) : $formatted->of($field, $translation) as $html) {
                    yield new Bridge\Html\FieldHtml(
                        field: $field,
                        langcode: $langcode,
                        html: $html,
                    );
                }
            }
        }
    }
}

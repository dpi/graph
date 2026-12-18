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
 * The event is dispatched for the default revision of each entity. The event is
 * dispatched again for the latest revision when the latest revision is a
 * forward revision. So a listener may run twice for one entity. Each edge added
 * here is in the revisions that $default and $latest name.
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
     * @param ContentEntityInterface $entity
     *   the revision, which is the default revision, the latest revision, or
     *   both
     * @param Id\NodeId $from
     *   the entity node id, the same for every revision of the entity
     * @param bool $default
     *   whether the revision is the default revision
     * @param bool $latest
     *   whether the revision is the latest revision
     */
    public function __construct(
        public readonly Bridge\Source\Load\EntityGraphLoad $load,
        public readonly ContentEntityInterface $entity,
        public readonly Id\NodeId $from,
        public readonly bool $default,
        public readonly bool $latest,
    ) {
    }

    /**
     * Adds an edge from this entity, in this revision.
     *
     * When $followed is false, the edge is in neither revision. No search
     * follows the edge.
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
        $this->load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $this->from,
            to: $to,
            relation: $relation,
            field: $field,
            langcode: $langcode,
            default: $followed && $this->default,
            latest: $followed && $this->latest,
            props: $props,
        ));
    }

    /**
     * Adds an edge between two other nodes that this entity leads to, in this
     * revision.
     *
     * For example, from the source URL of a redirect to the redirect target.
     * When $followed is false, the edge is in neither revision. No search
     * follows the edge.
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
        $this->load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $from,
            to: $to,
            relation: $relation,
            field: $field,
            langcode: $langcode,
            default: $followed && $this->default,
            latest: $followed && $this->latest,
            origin: $this->from,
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
     * language.
     *
     * @return \Generator<string, ContentEntityInterface>
     *   langcode, or EdgeSet::LANGCODE_ALL => the translation
     */
    public function translations(bool $translatable): \Generator
    {
        $languages = $this->load->languages;
        $source = $this->entity->getUntranslated();
        if (!$translatable || !$this->entity->isTranslatable() || [] === $languages) {
            yield Bridge\Source\Edge\EdgeSet::LANGCODE_ALL => $source;

            return;
        }

        foreach ($languages as $langcode) {
            yield $langcode => $this->entity->hasTranslation($langcode) ? $this->entity->getTranslation($langcode) : $source;
        }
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

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Node;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\Section;

/**
 * A Layout Builder section of an entity layout override as a graph node.
 *
 * The id is `drupal:section:entity_type:id:delta`, such as
 * `drupal:section:node:12:0`.
 *
 * A section is not an entity. A section is one item of the entity layout field,
 * so a section is known by the entity and the section delta. The entity has an
 * edge to each section. A section has an edge to each inline block (block
 * content that is not reusable) placed in the section. Like an inline block, a
 * section exists only inside the entity, so the `kind` is `embedded`. The
 * `type` is `layout_section` and the `bundle` is the layout plugin
 * (`layout_twocol_section`). A section has no `entityType` or `entityId`.
 */
final class LayoutSectionNode implements EntityNodeInterface, \Stringable
{
    public const PREFIX = 'drupal:section:';

    /**
     * The `type` of a section node, where an entity node has the entity type.
     *
     * Anchors and carriers can then select sections alongside entity types.
     */
    public const NODE_TYPE = 'layout_section';

    /**
     * Gets the section, loaded on first use when the node was read back from
     * the graph.
     *
     * @throws \RuntimeException
     *   when the entity or the section no longer exists
     */
    public Section $section {
        get => $this->loaded ??= self::load($this->drupalEntity, $this->delta);
    }

    private function __construct(
        public readonly Bridge\Entity\EntityId $drupalEntity,
        public readonly int $delta,
        private ?Section $loaded = null,
    ) {
    }

    /**
     * Gets the section at this delta of the entity layout.
     */
    public static function fromSection(Section $section, Bridge\Entity\EntityId $drupalEntity, int $delta): self
    {
        return new self(
            drupalEntity: $drupalEntity,
            delta: $delta,
            loaded: $section,
        );
    }

    /**
     * Checks whether a node in the graph is a section node.
     */
    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        return self::is($nodeId);
    }

    /**
     * Makes the node of a section from the node id
     * (`drupal:section:entity_type:id:delta`), without loading the entity.
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $rest = self::is($nodeId) ? substr($id, strlen(self::PREFIX)) : '';
        $first = strpos($rest, ':');
        $last = strrpos($rest, ':');
        if (false === $first || $first === $last || 0 === $first || !ctype_digit(substr($rest, $last + 1))) {
            throw new \InvalidArgumentException(sprintf('A section node is %sentity_type:id:delta, got "%s"', self::PREFIX, $id));
        }

        return new self(
            drupalEntity: Bridge\Entity\EntityId::of(substr($rest, 0, $first), substr($rest, $first + 1, $last - $first - 1)),
            delta: (int) substr($rest, $last + 1),
        );
    }

    public function id(): Id\NodeId
    {
        return self::for($this->drupalEntity, $this->delta);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    /**
     * Checks whether a graph node id is a section node id.
     */
    public static function is(Id\NodeId $nodeId): bool
    {
        return str_starts_with($nodeId->value, self::PREFIX);
    }

    /**
     * Makes the node id of the section at this delta of an entity layout.
     */
    public static function for(Bridge\Entity\EntityId $drupalEntity, int $delta): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $drupalEntity . ':' . $delta);
    }

    /**
     * Gets the administrative label of the section, or else the section
     * position in the layout.
     *
     * The position label is `Section 1` for the first section. The position
     * label is also used when the section was removed after the graph was
     * built.
     */
    public function label(): string
    {
        try {
            $label = $this->section->getLayoutSettings()['label'] ?? null;
        } catch (\RuntimeException) {
            $label = null;
        }

        return is_string($label) && '' !== $label ? $label : (string) new TranslatableMarkup('Section @number', ['@number' => $this->delta + 1]);
    }

    private static function load(Bridge\Entity\EntityId $drupalEntity, int $delta): Section
    {
        if (!class_exists(Section::class)) {
            throw new \RuntimeException(sprintf('There is no section for node "%s": Layout Builder is not installed', self::for($drupalEntity, $delta)->value));
        }
        $entity = \Drupal::entityTypeManager()->getStorage($drupalEntity->entityTypeId)->load($drupalEntity->id);
        $section = $entity instanceof FieldableEntityInterface && $entity->hasField(OverridesSectionStorage::FIELD_NAME)
            ? $entity->get(OverridesSectionStorage::FIELD_NAME)->get($delta)->section ?? null
            : null;

        return $section instanceof Section ? $section : throw new \RuntimeException(sprintf('There is no section for node "%s"', self::for($drupalEntity, $delta)->value));
    }

    public function props(): Bridge\Props\LayoutSectionNodeProps
    {
        $props = [
            'type' => self::NODE_TYPE,
            'bundle' => $this->section->getLayoutId(),
            'kind' => EntityKind::Embedded->value,
            'hostEntityType' => $this->drupalEntity->entityTypeId,
            'hostEntityId' => $this->drupalEntity->id,
            'delta' => $this->delta,
        ];
        $label = $this->section->getLayoutSettings()['label'] ?? null;
        if (is_string($label) && '' !== $label) {
            $props['label'] = $label;
        }

        return Bridge\Props\LayoutSectionNodeProps::of($props);
    }
}

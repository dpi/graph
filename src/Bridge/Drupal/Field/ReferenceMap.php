<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Field;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\link\LinkItemInterface;
use Drupal\text\Plugin\Field\FieldType\TextItemBase;
use Drupal\user\EntityOwnerInterface;

/**
 * Finds the reference fields of each entity type and bundle.
 *
 * The fields are worked out once from the field definitions. A reference
 * field is a field whose item class is an entity reference item
 * (EntityReferenceItem), and whose target is a content entity type. The entity
 * reference, file and image fields are reference fields. So is a field type
 * of another module whose item class extends one of these item classes. These
 * fields are skipped:
 *
 * - references to config entities, such as the node `type` and the user `roles`
 * - the fields that only record who made a revision or a translation
 * - the owner field of an entity with an owner (EntityOwnerInterface), since
 *   OwnerListener links the owner
 *
 * A dynamic entity reference (DYNAMIC_TYPE) is a reference field when any
 * entity type the field may reference is content.
 *
 * The Layout Builder field of each bundle (`layout_section`) is also found,
 * since the sections are separate nodes. So are the formatted text fields of
 * each bundle (TextItemBase), since the HTML may link to files on disk, the
 * link fields (LinkItemInterface), and the fields of the Video Embed Field
 * module (VIDEO_EMBED_TYPE). The fields of the YouTube Field module
 * (YOUTUBE_TYPE) and of the Iframe module (IFRAME_TYPE) are found by field
 * type (urlFields()).
 */
final class ReferenceMap
{
    /**
     * The field type of Dynamic Entity Reference.
     *
     * The items have a `target_type` beside the `target_id`.
     */
    public const DYNAMIC_TYPE = 'dynamic_entity_reference';

    /**
     * Base fields that record who made a change, not what the content is.
     */
    private const METADATA_FIELDS = ['content_translation_uid'];

    /**
     * The field type of a Layout Builder override.
     */
    public const LAYOUT_TYPE = 'layout_section';

    /**
     * The field type of the Video Embed Field module.
     *
     * The `value` of each item is the URL of a video.
     */
    public const VIDEO_EMBED_TYPE = 'video_embed_field';

    /**
     * The field type of the YouTube Field module.
     *
     * The `input` of each item is the URL of a video, and the `video_id` is
     * the id of that video.
     */
    public const YOUTUBE_TYPE = 'youtube';

    /**
     * The field type of the Iframe module.
     *
     * The `url` of each item is the uri of the page in the iframe, stored as
     * a link field stores a uri.
     */
    public const IFRAME_TYPE = 'iframe';

    /**
     * The properties of a formatted text item that may contain HTML.
     */
    private const TEXT_PROPERTIES = ['value', 'summary'];

    /**
     * @var array<string, list<ReferenceField>>
     *   keyed "entity_type:bundle"
     */
    private array $fields = [];

    /**
     * @var array<string, list<LayoutField>>
     *   keyed "entity_type:bundle"
     */
    private array $layoutFields = [];

    /**
     * @var array<string, list<TextField>>
     *   keyed "entity_type:bundle"
     */
    private array $textFields = [];

    /**
     * @var array<string, list<LinkField>>
     *   keyed "entity_type:bundle"
     */
    private array $linkFields = [];

    /**
     * @var array<string, list<VideoEmbedField>>
     *   keyed "entity_type:bundle"
     */
    private array $videoEmbedFields = [];

    /**
     * @var array<string, list<UrlField>>
     *   keyed "field_type:entity_type:bundle"
     */
    private array $urlFields = [];

    public function __construct(
        private readonly EntityFieldManagerInterface $entityFieldManager,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    /**
     * Forgets the fields of every bundle, so the fields are read again when
     * next needed.
     *
     * Call this after a field is added, changed or removed.
     */
    public function reset(): void
    {
        $this->fields = $this->layoutFields = $this->textFields = $this->linkFields = $this->videoEmbedFields = $this->urlFields = [];
    }

    /**
     * @return list<ReferenceField>
     */
    public function fields(string $entityTypeId, string $bundle): array
    {
        return $this->fields[$entityTypeId . ':' . $bundle] ??= $this->build($entityTypeId, $bundle);
    }

    /**
     * @return list<LayoutField>
     */
    public function layoutFields(string $entityTypeId, string $bundle): array
    {
        return $this->layoutFields[$entityTypeId . ':' . $bundle] ??= $this->buildLayoutFields($entityTypeId, $bundle);
    }

    /**
     * @return list<TextField>
     */
    public function textFields(string $entityTypeId, string $bundle): array
    {
        return $this->textFields[$entityTypeId . ':' . $bundle] ??= $this->buildTextFields($entityTypeId, $bundle);
    }

    /**
     * @return list<LinkField>
     */
    public function linkFields(string $entityTypeId, string $bundle): array
    {
        return $this->linkFields[$entityTypeId . ':' . $bundle] ??= $this->buildLinkFields($entityTypeId, $bundle);
    }

    /**
     * @return list<VideoEmbedField>
     */
    public function videoEmbedFields(string $entityTypeId, string $bundle): array
    {
        return $this->videoEmbedFields[$entityTypeId . ':' . $bundle] ??= $this->buildVideoEmbedFields($entityTypeId, $bundle);
    }

    /**
     * Gets the fields of one field type whose items each contain one URL.
     *
     * @param string $fieldType
     *   YOUTUBE_TYPE or IFRAME_TYPE
     *
     * @return list<UrlField>
     */
    public function urlFields(string $entityTypeId, string $bundle, string $fieldType): array
    {
        return $this->urlFields[$fieldType . ':' . $entityTypeId . ':' . $bundle] ??= $this->buildUrlFields($entityTypeId, $bundle, $fieldType);
    }

    /**
     * @return list<ReferenceField>
     */
    private function build(string $entityTypeId, string $bundle): array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if (!$entityType instanceof ContentEntityTypeInterface) {
            return [];
        }
        $skip = [...array_values($this->ids->revisionMetadataKeys($entityTypeId)), ...self::METADATA_FIELDS];
        if ($this->ids->hasKey($entityTypeId, 'owner') && is_subclass_of($entityType->getClass(), EntityOwnerInterface::class)) {
            $skip[] = $this->ids->key($entityTypeId, 'owner');
        }

        $fields = [];
        foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
            if (in_array($name, $skip, true)) {
                continue;
            }
            if (self::DYNAMIC_TYPE === $definition->getType()) {
                $targets = $this->dynamicTargets($definition->getFieldStorageDefinition()->getSettings());
                if ([] !== $targets) {
                    $fields[] = new ReferenceField((string) $name, $targets, $definition->isTranslatable(), true);
                }
                continue;
            }
            // A field type that extends a reference item has another field type id, so the item class is checked.
            if (!is_a($definition->getItemDefinition()->getClass(), EntityReferenceItem::class, true)) {
                continue;
            }
            $target = $definition->getSetting('target_type');
            if (!is_string($target) || !$this->entityTypeManager->getDefinition($target, false) instanceof ContentEntityTypeInterface) {
                continue;
            }
            $fields[] = new ReferenceField((string) $name, [$target], $definition->isTranslatable());
        }

        return $fields;
    }

    /**
     * Gets the content entity types a dynamic entity reference may reference,
     * from the field storage settings.
     *
     * The settings are read as the field reads them. With
     * `exclude_entity_types`, the types are every content entity type except
     * those in `entity_type_ids`. Otherwise the types are only those in
     * `entity_type_ids`.
     *
     * @param array<string, mixed> $settings
     *
     * @return list<string>
     */
    private function dynamicTargets(array $settings): array
    {
        $listed = is_array($settings['entity_type_ids'] ?? null) ? array_filter($settings['entity_type_ids'], 'is_string') |> array_values(...) : [];
        $exclude = (bool) ($settings['exclude_entity_types'] ?? true);

        $targets = [];
        foreach ($this->entityTypeManager->getDefinitions() as $id => $definition) {
            if ($definition instanceof ContentEntityTypeInterface && $exclude !== in_array((string) $id, $listed, true)) {
                $targets[] = (string) $id;
            }
        }

        return $targets;
    }

    /**
     * @return list<LayoutField>
     */
    private function buildLayoutFields(string $entityTypeId, string $bundle): array
    {
        if (!$this->entityTypeManager->getDefinition($entityTypeId) instanceof ContentEntityTypeInterface) {
            return [];
        }

        $fields = [];
        foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
            if (self::LAYOUT_TYPE === $definition->getType()) {
                $fields[] = new LayoutField((string) $name, $definition->isTranslatable());
            }
        }

        return $fields;
    }

    /**
     * @return list<TextField>
     */
    private function buildTextFields(string $entityTypeId, string $bundle): array
    {
        if (!$this->entityTypeManager->getDefinition($entityTypeId) instanceof ContentEntityTypeInterface) {
            return [];
        }

        $fields = [];
        foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
            if (!is_a($definition->getItemDefinition()->getClass(), TextItemBase::class, true)) {
                continue;
            }
            $properties = array_values(array_intersect(self::TEXT_PROPERTIES, array_keys($definition->getFieldStorageDefinition()->getPropertyDefinitions())));
            $fields[] = new TextField((string) $name, $definition->isTranslatable(), $properties);
        }

        return $fields;
    }

    /**
     * @return list<LinkField>
     */
    private function buildLinkFields(string $entityTypeId, string $bundle): array
    {
        if (!$this->entityTypeManager->getDefinition($entityTypeId) instanceof ContentEntityTypeInterface) {
            return [];
        }

        $fields = [];
        foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
            if (is_a($definition->getItemDefinition()->getClass(), LinkItemInterface::class, true)) {
                $fields[] = new LinkField((string) $name, $definition->isTranslatable());
            }
        }

        return $fields;
    }

    /**
     * @return list<VideoEmbedField>
     */
    private function buildVideoEmbedFields(string $entityTypeId, string $bundle): array
    {
        if (!$this->entityTypeManager->getDefinition($entityTypeId) instanceof ContentEntityTypeInterface) {
            return [];
        }

        $fields = [];
        foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
            if (self::VIDEO_EMBED_TYPE === $definition->getType()) {
                $fields[] = new VideoEmbedField((string) $name, $definition->isTranslatable());
            }
        }

        return $fields;
    }

    /**
     * @return list<UrlField>
     */
    private function buildUrlFields(string $entityTypeId, string $bundle, string $fieldType): array
    {
        if (!$this->entityTypeManager->getDefinition($entityTypeId) instanceof ContentEntityTypeInterface) {
            return [];
        }

        $fields = [];
        foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
            if ($fieldType === $definition->getType()) {
                $fields[] = new UrlField((string) $name, $definition->isTranslatable());
            }
        }

        return $fields;
    }
}

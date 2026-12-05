<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Html;

/**
 * An entity embedded in HTML (HtmlEmbeds).
 *
 * The entity is known by uuid, or by id when the embed has no uuid.
 */
final readonly class EmbeddedEntity
{
    /**
     * @param string|null $uuid
     *   the uuid, when the embed has one
     * @param string|null $id
     *   the id, only when the embed has no uuid
     */
    public function __construct(
        public string $entityType,
        public ?string $uuid,
        public ?string $id,
    ) {
        if ((null === $uuid) === (null === $id)) {
            throw new \InvalidArgumentException('An embedded entity has a uuid or an id');
        }
    }

    /**
     * Gets a key that is the same for two embeds of the same entity written the
     * same way.
     */
    public function key(): string
    {
        return $this->entityType . (null !== $this->uuid ? ':uuid:' . $this->uuid : ':id:' . $this->id);
    }
}

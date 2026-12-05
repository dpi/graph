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
use Dpi\Graph\Node;

/**
 * A graph node of a Drupal entity, or of a part of an entity.
 *
 * The node is the entity node, content (DrupalEntityNode) or config
 * (DrupalConfigEntityNode). Or the node is a part of an entity that is not an
 * entity, such as a Layout Builder section of the entity layout
 * (LayoutSectionNode). The entity of a section is the entity whose layout
 * contains the section.
 *
 * A user may see the node when the user may see the entity, so the entity is
 * known without loading the entity.
 */
interface EntityNodeInterface extends Node\NodeInterface
{
    /**
     * The property of an entity node that says the entity exists.
     */
    public const PRESENT = 'present';

    /**
     * Gets the entity, such as `node` `12`.
     *
     * For a section, the entity is the entity whose layout contains the
     * section.
     */
    public Bridge\Entity\EntityId $drupalEntity { get; }
}

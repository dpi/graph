<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Props;

/**
 * The properties of a Layout Builder section node (LayoutSectionNode).
 *
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), and the
 * `bundle`, which is the section layout plugin (`layout_twocol_section`). The
 * properties also have the entity whose layout contains the section
 * (`hostEntityType`, `hostEntityId`), and the section `delta` in the layout.
 */
final class LayoutSectionNodeProps implements Props\NodePropsInterface
{
    use BundlePropsTrait;
    use DrupalNodePropsTrait;

    public ?string $hostEntityType {
        get => $this->string('hostEntityType');
    }

    public ?string $hostEntityId {
        get => $this->string('hostEntityId');
    }

    /**
     * The entity whose layout contains the section, or null when the props have
     * no `hostEntityType` and `hostEntityId`.
     */
    public ?Bridge\Entity\EntityId $host {
        get => null === $this->hostEntityType || null === $this->hostEntityId ? null : Bridge\Entity\EntityId::of($this->hostEntityType, $this->hostEntityId);
    }

    public ?int $delta {
        get => $this->int('delta');
    }
}

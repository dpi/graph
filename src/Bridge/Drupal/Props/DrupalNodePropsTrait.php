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
 * The properties that every node of a Drupal source may have.
 *
 * `type`, `kind` and `label` are added to NodePropsTrait. The `type` is an
 * entity type, or the kind of node, such as `url`.
 *
 * A node with a bundle, or a property that works as a bundle, uses
 * BundlePropsTrait as well.
 */
trait DrupalNodePropsTrait
{
    use Props\NodePropsTrait;

    public ?string $type {
        get => $this->string('type');
    }

    /**
     * Whether the node stands alone, is embedded or is a locator.
     *
     * Null when the props have no `kind`. For example, an entity only named by
     * a reference has no `kind`.
     */
    public ?Bridge\Node\EntityKind $kind {
        get => Bridge\Node\EntityKind::tryFrom($this->string('kind') ?? '');
    }

    public ?string $label {
        get => $this->string('label');
    }
}

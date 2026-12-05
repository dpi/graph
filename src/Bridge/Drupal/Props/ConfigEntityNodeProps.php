<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Props;

/**
 * The properties of a config entity node (DrupalConfigEntityNode).
 *
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), and the
 * entity `entityType`, `entityId`, `uuid` and `present` (EntityPropsTrait).
 *
 * A config entity has no bundle, revisions or translations. A source may add
 * more properties. For example, a block node has `theme`, `region`, `plugin`
 * and `weight` (BlockGraphSource).
 */
final class ConfigEntityNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;
    use EntityPropsTrait;
}

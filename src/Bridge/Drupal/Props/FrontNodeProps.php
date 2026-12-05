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
 * The properties of the front page node (FrontNode).
 *
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), and the
 * `path` of the front page in the site settings (`/node/12`).
 */
final class FrontNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;

    public ?string $path {
        get => $this->string('path');
    }
}

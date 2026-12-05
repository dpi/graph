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
 * The properties of a verbatim link node (VerbatimLinkNode).
 *
 * The properties are `type` and `kind` (DrupalNodePropsTrait), the `link` as
 * written, and `normalised`. The `normalised` property is always false. The
 * normalised node the link leads to has `normalised` true.
 */
final class VerbatimLinkNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;

    public ?string $link {
        get => $this->string('link');
    }

    public ?bool $normalised {
        get => $this->bool('normalised');
    }
}

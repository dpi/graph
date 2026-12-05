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
 * The properties of a display mode node (DisplayModeNode).
 *
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), the
 * `context` (`view`, `form`), the `targetEntityType` and the `mode`.
 */
final class DisplayModeNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;

    /**
     * A view mode or a form mode, or null when the props have no `context`.
     */
    public ?Bridge\Entity\DisplayContext $context {
        get => Bridge\Entity\DisplayContext::tryFrom($this->string('context') ?? '');
    }

    public ?string $targetEntityType {
        get => $this->string('targetEntityType');
    }

    public ?string $mode {
        get => $this->string('mode');
    }
}

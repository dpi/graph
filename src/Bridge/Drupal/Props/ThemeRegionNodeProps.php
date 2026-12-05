<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Props;

/**
 * The properties of a theme region node (ThemeRegionNode).
 *
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), the
 * `theme` and the `region`. The `label` is the region name from the theme.
 */
final class ThemeRegionNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;

    public ?string $theme {
        get => $this->string('theme');
    }

    public ?string $region {
        get => $this->string('region');
    }
}

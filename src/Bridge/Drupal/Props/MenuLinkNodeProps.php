<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Props;

/**
 * The properties of a menu link node (MenuLinkNode).
 *
 * The link is not an entity. The properties are `type`, `kind` and `label`
 * (DrupalNodePropsTrait), the link `pluginId`, the `menu` that contains the
 * link, and the `provider`, which is the module that defines the link.
 */
final class MenuLinkNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;

    public ?string $pluginId {
        get => $this->string('pluginId');
    }

    public ?string $menu {
        get => $this->string('menu');
    }

    public ?string $provider {
        get => $this->string('provider');
    }
}

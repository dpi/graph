<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Props;

/**
 * The properties of a plugin definition node (PluginDefinitionNode).
 *
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), the
 * `pluginType` (`field.widget`, `field.formatter`) and `pluginId`. When the
 * definition has a provider, the `provider` is the module that defines the
 * plugin.
 */
final class PluginDefinitionNodeProps implements Props\NodePropsInterface
{
    use DrupalNodePropsTrait;

    public ?string $pluginType {
        get => $this->string('pluginType');
    }

    public ?string $pluginId {
        get => $this->string('pluginId');
    }

    public ?string $provider {
        get => $this->string('provider');
    }
}

<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Props;

/**
 * The properties of a site URL node (UrlNode).
 *
 * The properties are `type` and `kind` (DrupalNodePropsTrait), the absolute
 * `url`, the `base` URL, and `urlType` when known (UrlType). The `base` URL is
 * also the `bundle`, so the Graph tab offers URLs by base URL (DrupalFacets).
 */
final class UrlNodeProps implements Props\NodePropsInterface
{
    use BundlePropsTrait;
    use DrupalNodePropsTrait;

    public ?string $url {
        get => $this->string('url');
    }

    public ?string $base {
        get => $this->string('base');
    }

    public ?string $urlType {
        get => $this->string('urlType');
    }
}

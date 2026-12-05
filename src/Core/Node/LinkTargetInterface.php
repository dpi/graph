<?php

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Source;

/**
 * A node that a link leads to, once the link is normalised.
 *
 * For example, a page URL of the site, the front page, or a resource on
 * another site.
 *
 * @phpstan-sealed Source\Remote\RemoteNode
 */
interface LinkTargetInterface extends NodeInterface
{
}

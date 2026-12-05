<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;

/**
 * A node that a link leads to, once the link is normalised.
 *
 * For example, a page URL of the site, the front page, or a resource on
 * another site.
 *
 * @phpstan-sealed Bridge\Node\UrlNode|Bridge\Node\FrontNode|Source\Remote\RemoteNode
 */
interface LinkTargetInterface extends NodeInterface
{
}

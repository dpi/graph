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
 * The properties of any node that a Drupal source makes.
 *
 * Read the properties with of(), such as `DrupalNodeProps::of($props)->bundle`,
 * whatever the node class.
 *
 * Each node class of this package has a separate props class
 * (DrupalPropsFactory). DrupalNodeProps is for a node of no known class, or for
 * reading every node the same way.
 */
final class DrupalNodeProps implements Props\NodePropsInterface
{
    use BundlePropsTrait;
    use DrupalNodePropsTrait;
}

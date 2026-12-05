<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Fixture;

use Dpi\Graph\Props;

/**
 * The props of a DemoData road, typed like app edge props (see
 * CityPropsFactory).
 */
final class RoadProps implements Props\EdgePropsInterface
{
    use Props\EdgePropsTrait;

    public int|float|null $distanceKm {
        get => $this->weight('distanceKm');
    }
}

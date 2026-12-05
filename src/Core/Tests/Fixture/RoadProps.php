<?php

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

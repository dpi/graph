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
 * The props of a DemoData city, typed like app node props (see
 * CityPropsFactory).
 */
final class CityProps implements Props\NodePropsInterface
{
    use Props\NodePropsTrait;

    public ?string $name {
        get => $this->string('name');
    }
}

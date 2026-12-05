<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

/**
 * Implements EdgePropsInterface: PropsTrait, plus the reserved keys in
 * EdgeProps::RESERVED, the edge origins, and weights.
 */
trait EdgePropsTrait
{
    use OriginsTrait;
    use PropsTrait;

    final public function weight(string $key): int|float|null
    {
        $value = $this->number($key);

        // NAN fails every comparison, so `>= 0` also turns NAN away
        return null !== $value && $value >= 0 ? $value : null;
    }

    /**
     * @return list<string>
     */
    final protected static function reserved(): array
    {
        return EdgeProps::RESERVED;
    }
}

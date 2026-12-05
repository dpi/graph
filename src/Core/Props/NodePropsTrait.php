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
 * Implements NodePropsInterface: PropsTrait, plus the reserved keys in
 * NodeProps::RESERVED, and the node origins.
 *
 * A custom props class uses NodePropsTrait and adds accessors, such as
 * `public ?string $category { get => $this->string('category'); }`. Property
 * hooks need a class that is not readonly.
 */
trait NodePropsTrait
{
    use OriginsTrait;
    use PropsTrait;

    /**
     * @return list<string>
     */
    final protected static function reserved(): array
    {
        return NodeProps::RESERVED;
    }
}

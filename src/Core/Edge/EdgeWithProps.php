<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Edge;

use Dpi\Graph\Props;

/**
 * An edge with properties: the edge id (with both nodes), and the properties
 * without `from` and `to`.
 *
 * @phpstan-import-type PropValue from Props\PropsInterface
 *
 * @phpstan-type EdgeArray array{from: string, to: string, ...<string, PropValue>}
 */
final readonly class EdgeWithProps
{
    public function __construct(
        public Edge $id,
        public Props\EdgePropsInterface $props,
    ) {
    }

    /**
     * The properties, with `from` and `to` added.
     *
     * @return EdgeArray
     */
    public function toArray(): array
    {
        $values = $this->props->toArray();
        $values['from'] = $this->id->from->id()->value;
        $values['to'] = $this->id->to->id()->value;

        return $values;
    }
}

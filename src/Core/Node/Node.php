<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A basic node with only an id.
 */
final readonly class Node implements NodeInterface, \Stringable
{
    public function __construct(
        private Id\NodeId $id,
    ) {
    }

    public static function applies(Id\NodeId $id, Props\NodePropsInterface $props): bool
    {
        // A plain Node needs only an id.
        return true;
    }

    public static function fromStored(Id\NodeId $id, Props\NodePropsInterface $props): static
    {
        return new self(id: $id);
    }

    public function id(): Id\NodeId
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->id->value;
    }
}

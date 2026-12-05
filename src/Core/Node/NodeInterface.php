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
 * An implementation of NodeInterface may be combined with \Dpi\Graph\Node\NodeWithProps to add properties.
 *
 * All Nodes must be constructed via NodeRepository.
 */
interface NodeInterface
{
    public function id(): Id\NodeId;

    /**
     * Whether fromStored() can build this class from the stored id and
     * properties.
     */
    public static function applies(Id\NodeId $id, Props\NodePropsInterface $props): bool;

    /**
     * Builds a node object of this class from the stored id and properties.
     * Call fromStored() only when applies() returns true.
     *
     * @throws \InvalidArgumentException
     *   when applies() would return false
     */
    public static function fromStored(Id\NodeId $id, Props\NodePropsInterface $props): static;
}

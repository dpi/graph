<?php

declare(strict_types=1);

namespace Dpi\Graph\Props;

/**
 * Edge properties.
 *
 * This is the default EdgePropsInterface.
 */
final readonly class EdgeProps implements EdgePropsInterface
{
    use EdgePropsTrait;

    /**
     * Keys that edge props never contain. `from` and `to` are the two edge
     * nodes, which together are the edge id.
     */
    public const RESERVED = ['from', 'to'];
}

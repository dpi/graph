<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Facet;

use Dpi\Graph\Filter;

/**
 * A labelled selector that a source suggests for a UI, such as "File"
 * (`['type' => 'file']`).
 *
 * A facet can have narrower children, such as "Image"
 * (`['type' => 'file', 'kind' => 'image']`). Sources suggest only useful
 * selectors, not every combination of properties.
 */
final readonly class Facet
{
    /**
     * @param string|\Stringable $label
     *   the singular name of the matched nodes, such as "File" or "Image"
     * @param string|\Stringable|null $pluralLabel
     *   the plural name of the matched nodes; null to use $label
     * @param Facets $children
     *   narrower facets: each child selector has the properties of this facet,
     *   plus more
     */
    public function __construct(
        public Filter\Selector $selector,
        public string|\Stringable $label,
        public string|\Stringable|null $pluralLabel = null,
        public Facets $children = new Facets(),
    ) {
    }

    public function label(): string
    {
        return (string) $this->label;
    }

    /**
     * The plural label, or the label when there is no plural label.
     */
    public function pluralLabel(): string
    {
        return (string) ($this->pluralLabel ?? $this->label);
    }
}

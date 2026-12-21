<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Revision;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;

/**
 * Which edges a search follows: the edges of one revision state, and
 * optionally of one language.
 *
 * The revision state becomes a condition on the edge prop of the same name,
 * such as `current = true`. The language becomes `langcode in (fr, *)`.
 */
final readonly class Perspective
{
    /**
     * @param string|null $langcode
     *   the language, or null for every language
     */
    private function __construct(
        public RevisionState $revision,
        public ?string $langcode,
    ) {
    }

    /**
     * @param string|null $langcode
     *   the language, or null for every language
     */
    public static function of(RevisionState $revision = RevisionState::Current, ?string $langcode = null): self
    {
        return new self(
            revision: $revision,
            langcode: $langcode,
        );
    }

    /**
     * Gets the conditions an edge must meet.
     *
     * @return list<Filter\Condition>
     */
    public function conditions(): array
    {
        return [
            $this->revision->condition(),
            ...null === $this->langcode ? [] : [Filter\Condition::in('langcode', [$this->langcode, Bridge\Source\Edge\EdgeSet::LANGCODE_ALL])],
        ];
    }

    /**
     * Gets a path filter that follows only the edges in this perspective.
     */
    public function filter(): Filter\PathFilter
    {
        return new Filter\PathFilter(edges: $this->conditions());
    }
}

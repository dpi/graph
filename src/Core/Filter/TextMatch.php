<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter;

use Dpi\Graph\Props;

/**
 * A partial match on a string property: the value starts with, ends with or
 * contains the text.
 *
 * Only a string value can match. A missing property, number, boolean or list never matches.
 *
 * With $ignoreCase, the value and the text are converted to lower case first
 * (mb_strtolower() in PHP, toLower() in Cypher).
 */
final readonly class TextMatch
{
    private function __construct(
        public string $prop,
        public TextOp $op,
        public string $text,
        public bool $ignoreCase,
    ) {
        Props\Props::assertKey($prop);
    }

    public static function startsWith(string $prop, string $text, bool $ignoreCase = false): self
    {
        return new self(
            prop: $prop,
            op: TextOp::StartsWith,
            text: $text,
            ignoreCase: $ignoreCase,
        );
    }

    public static function endsWith(string $prop, string $text, bool $ignoreCase = false): self
    {
        return new self(
            prop: $prop,
            op: TextOp::EndsWith,
            text: $text,
            ignoreCase: $ignoreCase,
        );
    }

    public static function contains(string $prop, string $text, bool $ignoreCase = false): self
    {
        return new self(
            prop: $prop,
            op: TextOp::Contains,
            text: $text,
            ignoreCase: $ignoreCase,
        );
    }

    /**
     * Tests the match on a property value.
     *
     * Pass null when the property is missing.
     */
    public function matches(mixed $actual): bool
    {
        if (!is_string($actual)) {
            return false;
        }
        [$value, $text] = $this->ignoreCase ? [mb_strtolower($actual), mb_strtolower($this->text)] : [$actual, $this->text];

        return match ($this->op) {
            TextOp::StartsWith => str_starts_with($value, $text),
            TextOp::EndsWith => str_ends_with($value, $text),
            TextOp::Contains => str_contains($value, $text),
        };
    }
}

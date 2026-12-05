<?php

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

use Dpi\Graph\Filter;

/**
 * Selects the nodes or edges with string properties that match every TextMatch
 * in $text: starts with, ends with or contains, with optional case-insensitive
 * matching.
 */
interface TextCriteriaInterface extends CriteriaInterface
{
    /**
     * @var list<Filter\TextMatch>
     */
    public array $text { get; }
}

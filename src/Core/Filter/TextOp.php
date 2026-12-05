<?php

declare(strict_types=1);

namespace Dpi\Graph\Filter;

/**
 * How a TextMatch compares a string property with the TextMatch text.
 */
enum TextOp: string
{
    case StartsWith = 'starts-with';
    case EndsWith = 'ends-with';
    case Contains = 'contains';
}

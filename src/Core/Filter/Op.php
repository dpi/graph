<?php

declare(strict_types=1);

namespace Dpi\Graph\Filter;

/**
 * Comparison operators.
 *
 * Every adapter must support these.
 */
enum Op: string
{
    case Eq = '=';
    case Ne = '!=';
    case Lt = '<';
    case Lte = '<=';
    case Gt = '>';
    case Gte = '>=';
    case In = 'in';
}

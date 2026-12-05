<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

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

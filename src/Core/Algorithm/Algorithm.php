<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm;

/**
 * Interface for an algorithm service.
 *
 * Declares no methods. Each algorithm is its own interface extending this one,
 * and its class-string is the key passed to
 * AlgorithmProviderInterface::algorithm() to get the service. The shared parent
 * lets that lookup be typed generically as `T of Algorithm`.
 */
interface Algorithm
{
}

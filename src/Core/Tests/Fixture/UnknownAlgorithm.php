<?php

declare(strict_types=1);

namespace Dpi\Graph\Tests\Fixture;

use Dpi\Graph\Algorithm;

/**
 * An algorithm that no adapter supports.
 */
interface UnknownAlgorithm extends Algorithm\Algorithm
{
}

<?php

/*
 * This file is part of dpi/graph-symfony-dev.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * Boots the standard Symfony kernel.
 *
 * The graph services come from GraphBundle, enabled in config/bundles.php.
 */
class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}

<?php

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

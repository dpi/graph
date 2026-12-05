<?php

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests\Double;

use Dpi\Graph\Adapter;
use Dpi\Graph\Tests;

/**
 * Builds a RecordingAdapter for `recording://` DSNs.
 *
 * RecordingAdapter does not implement NodeFactoryAwareInterface.
 */
final class RecordingAdapterFactory implements Adapter\Factory\GraphAdapterFactoryInterface
{
    public function create(Adapter\Factory\Dsn $dsn): Tests\Double\RecordingAdapter
    {
        return new Tests\Double\RecordingAdapter();
    }

    public function supports(Adapter\Factory\Dsn $dsn): bool
    {
        return 'recording' === $dsn->getScheme();
    }
}

<?php

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests;

use Dpi\Graph\Adapter;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyInjection\GraphAdapterLocator::class)]
final class GraphAdapterLocatorTest extends TestCase
{
    public function testGet(): void
    {
        $adapter = new Tests\Double\RecordingAdapter();
        $locator = new DependencyInjection\GraphAdapterLocator([
            'a' => static fn (): Tests\Double\RecordingAdapter => $adapter,
        ]);

        self::assertSame($adapter, $locator->get('a'));
    }

    public function testNotAnAdapter(): void
    {
        $locator = new DependencyInjection\GraphAdapterLocator([
            'a' => static fn (): \stdClass => new \stdClass(),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "a" graph connection is not a ' . Adapter\GraphAdapterInterface::class);
        $locator->get('a');
    }
}

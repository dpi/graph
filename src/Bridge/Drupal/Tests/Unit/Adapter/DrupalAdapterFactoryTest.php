<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Adapter;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Adapter\DrupalAdapterFactory::class)]
final class DrupalAdapterFactoryTest extends TestCase
{
    /**
     * @param array<string, mixed> $info
     */
    #[TestWith([[], null])]
    #[TestWith([['prefix' => ''], null])]
    #[TestWith([['prefix' => 'test12345678'], 'test12345678'])]
    #[TestWith([['prefix' => 'Site_'], 'site'])]
    public function testTablePrefix(array $info, ?string $namespace): void
    {
        self::assertSame($namespace, Bridge\Adapter\DrupalAdapterFactory::namespace($info));
    }

    /**
     * A prefix that is not a namespace is refused.
     */
    public function testPrefixNotNamespace(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Bridge\Adapter\DrupalAdapterFactory::namespace(['prefix' => '1site']);
    }
}

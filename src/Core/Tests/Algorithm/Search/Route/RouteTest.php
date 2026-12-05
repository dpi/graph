<?php

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Route;

use Dpi\Graph\Algorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Algorithm\Search\Route\Route::class)]
final class RouteTest extends TestCase
{
    public function testDefaults(): void
    {
        $route = new Algorithm\Search\Route\Route(['id:a', 'id:b']);

        self::assertSame(['id:a', 'id:b'], $route->ids);
        self::assertNull($route->weight);
        self::assertNull($route->cost);
    }

    public function testWeightCost(): void
    {
        $route = new Algorithm\Search\Route\Route(ids: ['id:a'], weight: 1.5, cost: 0.0);

        self::assertSame(1.5, $route->weight);
        self::assertSame(0.0, $route->cost);
    }
}

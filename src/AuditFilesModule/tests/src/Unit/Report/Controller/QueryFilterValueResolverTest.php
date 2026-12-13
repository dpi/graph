<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report\Controller;

use Drupal\auditfiles\FileSystemKind;
use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\DefaultValueResolver;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadataFactory;

/**
 * Tests the resolver of report filters from the URL query.
 */
#[Attributes\CoversClass(Reports\Controller\QueryFilterValueResolver::class)]
#[Attributes\Group('auditfiles')]
final class QueryFilterValueResolverTest extends TestCase {

  /**
   * Tests that a filter parameter gets the filter of the request query.
   */
  public function testResolve(): void {
    $resolver = new ArgumentResolver(new ArgumentMetadataFactory(), [new Reports\Controller\QueryFilterValueResolver(), new DefaultValueResolver()]);
    $request = Request::create('/files', 'GET', ['mode' => 'directory', 'scheme' => 'public', 'file-system' => 'local', 'props' => 'bundle: image']);
    $controller = static fn(Reports\DiskFiles\DiskFileFilter $filter, Reports\PropsFilter $propsFilter, string $other = 'default'): array => [$filter, $propsFilter, $other];

    [$filter, $propsFilter, $other] = $controller(...$resolver->getArguments($request, $controller));
    self::assertTrue($filter->byDirectory);
    self::assertSame('public', $filter->scheme);
    self::assertSame(FileSystemKind::Local, $filter->kind);
    self::assertSame([['property' => 'bundle', 'value' => 'image']], $propsFilter->pairs);
    self::assertSame($propsFilter->pairs, $filter->propsFilter->pairs);
    self::assertSame('default', $other);
  }

  /**
   * Tests that an invalid value is skipped, rather than a 404 response.
   */
  public function testResolveInvalid(): void {
    $resolver = new ArgumentResolver(new ArgumentMetadataFactory(), [new Reports\Controller\QueryFilterValueResolver()]);
    $request = Request::create('/files', 'GET', ['file-system' => 'bogus', 'props' => ['bundle: image']]);
    $controller = static fn(Reports\DiskFiles\DiskFileFilter $filter): Reports\DiskFiles\DiskFileFilter => $filter;

    $filter = $controller(...$resolver->getArguments($request, $controller));
    self::assertNull($filter->kind);
    self::assertTrue($filter->propsFilter->isEmpty());
  }

}

<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\ParamConverter\ParamConverterInterface;
use Symfony\Component\Routing\Route;

/**
 * Converts the report of an export route to the controller of the report page.
 *
 * The report is a route default, not a part of the path. The value is the class of the controller of the report page
 * (ExportRoutes). A class that is not a report page controller is not found.
 *
 * @internal
 */
final readonly class ReportControllerConverter implements ParamConverterInterface {

  /**
   * The name of the route default of the report.
   */
  public const PARAMETER = 'report';

  public function __construct(
    private ClassResolverInterface $classResolver,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $name
   * @phpstan-param array<string, mixed> $defaults
   */
  public function convert($value, $definition, $name, array $defaults): ?Reports\Controller\FileReportControllerBase {
    if (!\is_string($value) || !\is_subclass_of($value, Reports\Controller\FileReportControllerBase::class)) {
      return NULL;
    }
    $controller = $this->classResolver->getInstanceFromDefinition($value);

    return $controller instanceof Reports\Controller\FileReportControllerBase ? $controller : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    return \is_array($definition) && ($definition['type'] ?? NULL) === self::class;
  }

}

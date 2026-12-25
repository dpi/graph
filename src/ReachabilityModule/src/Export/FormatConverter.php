<?php

declare(strict_types=1);

namespace Drupal\reachability\Export;

use Drupal\Core\ParamConverter\ParamConverterInterface;
use Symfony\Component\Routing\Route;

/**
 * Converts the format id in the path of an export route to the export format.
 *
 * An id of a format that the site does not have is not found.
 *
 * @internal
 */
final readonly class FormatConverter implements ParamConverterInterface {

  /**
   * The name of the path parameter of the format.
   */
  public const PARAMETER = 'format';

  public function __construct(
    private ReportExporter $exporter,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $name
   * @phpstan-param array<string, mixed> $defaults
   */
  public function convert($value, $definition, $name, array $defaults): ?ExportFormatInterface {
    return \is_string($value) ? $this->exporter->format($value) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    return \is_array($definition) && ($definition['type'] ?? NULL) === self::class;
  }

}

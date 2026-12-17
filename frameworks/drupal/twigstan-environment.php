<?php

declare(strict_types=1);

use Drupal\Core\Datetime\DateFormatter;
use Drupal\Core\Site\Settings;
use Drupal\Core\Template\TwigExtension;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Builds a Twig environment like Drupal's for TwigStan, without booting Drupal.
 *
 * TwigStan compiles the templates with this environment, so the environment
 * needs the Drupal filters, functions, tags and node visitors: `|t`,
 * `{% trans %}`, and the visitor that wraps each printed variable in
 * TwigExtension::renderVar(). Those come from TwigExtension, which is created
 * without the constructor services, as compiling never calls the services.
 *
 * The `format_date` filter calls DateFormatter::format(), and TwigStan reads
 * the class of each filter callable. So the date formatter is set to a
 * DateFormatter created without the constructor services.
 *
 * TwigExtension::getNodeVisitors() reads the `twig_sandbox_allowed_methods`
 * setting, so empty settings are initialised first.
 */
new Settings([]);

$extension = (new ReflectionClass(TwigExtension::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(TwigExtension::class, 'dateFormatter'))
  ->setValue($extension, (new ReflectionClass(DateFormatter::class))->newInstanceWithoutConstructor());

$loader = new FilesystemLoader();
// The `@graph`, `@auditfiles` and `@reachability` namespaces, as Drupal
// registers for the module templates.
$loader->addPath(__DIR__ . '/web/modules/custom/graph/templates', 'graph');
$loader->addPath(__DIR__ . '/web/modules/custom/auditfiles/templates', 'auditfiles');
$loader->addPath(__DIR__ . '/web/modules/custom/reachability/templates', 'reachability');

$environment = new Environment($loader, [
  'autoescape' => 'html',
  'strict_variables' => TRUE,
]);
$environment->addExtension($extension);

return $environment;

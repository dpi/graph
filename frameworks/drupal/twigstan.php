<?php

declare(strict_types=1);

use TwigStan\Config\TwigStanConfig;
use TwigStan\Error\IgnoreError;

/**
 * Analyses the graph, auditfiles and reachability module templates with TwigStan.
 *
 * Pinto renders the templates through the Drupal theme registry, so TwigStan
 * finds no render point in PHP. The variable types come from the
 * `{% types %}` tag at the top of each template instead.
 */
return TwigStanConfig::configure(__DIR__)
  ->phpstanConfigurationFile(__DIR__ . '/phpstan.neon')
  ->phpstanMemoryLimit('2G')
  ->twigEnvironmentLoader(__DIR__ . '/twigstan-environment.php')
  ->twigPaths(
    __DIR__ . '/web/modules/custom/graph/templates',
    __DIR__ . '/web/modules/custom/auditfiles/templates',
    __DIR__ . '/web/modules/custom/reachability/templates',
  )
  ->phpPaths(
    __DIR__ . '/web/modules/custom/graph/src',
    __DIR__ . '/web/modules/custom/auditfiles/src',
    __DIR__ . '/web/modules/custom/reachability/src',
  )
  ->analyzeTemplatesWithoutContext()
  ->ignoreErrors(
    // Each printed variable compiles to `yield TwigExtension::renderVar()`, and
    // renderVar() returns mixed.
    IgnoreError::messageAndIdentifier('~^Generator expects value type .+, mixed given\.$~', 'generator.valueType'),
    // The {% trans %} placeholders are renderVar() results too, so the
    // arguments of t() and formatPlural() are mixed.
    IgnoreError::messageAndIdentifier('~^Parameter #\d+ \$args of (function t|method Drupal\\\\Core\\\\StringTranslation\\\\TranslationManager::formatPlural\(\)) expects .+, array<string, mixed> given\.$~', 'argument.type'),
    // The compiled {% plural %} calls \Drupal::translation().
    IgnoreError::identifier('globalDrupalDependencyInjection.useDependencyInjection'),
  )
  ->reportUnmatchedIgnoredErrors(TRUE)
  ->create();

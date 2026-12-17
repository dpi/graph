<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

use Dpi\Graph\Tools;
use Dpi\NamespaceShortener\PhpCsFixer\NamespaceImportRootsFixer;

require_once __DIR__ . '/tools/PhpCsFixer/LicenseHeaderFixer.php';

$finder = PhpCsFixer\Finder::create()
  ->in([
      'src',
      'bench',
      'frameworks/symfony/src',
      'frameworks/symfony/tests',
      'tools',
  ])
  ->exclude([
      'cache',
      'vendor',
      'data',
      // The modules use PHP Codesniffer.
      'GraphModule',
      'AuditFilesModule',
      'ReachabilityModule',
  ])
  ->append([
      __DIR__ . '/.php-cs-fixer.dist.php',
      __DIR__ . '/phpunit.bootstrap.php',
      __DIR__ . '/tally.php',
  ]);

return (new PhpCsFixer\Config('Graph'))
    ->setRiskyAllowed(true)
    ->registerCustomFixers([
        new NamespaceImportRootsFixer(),
        new Tools\PhpCsFixer\LicenseHeaderFixer(
            root: __DIR__,
            defaultLicense: 'BSD-3-Clause',
            licenses: [
                'src/Bridge/Drupal/' => 'AGPL-3.0-or-later',
            ],
        ),
    ])
    ->setFinder($finder)
    ->setRules([
        'Dpi/namespace_import_roots' => [
            'roots' => [
                'Dpi\Graph\*',
                'Dpi\Graph\Adapter\Bridge\*',
                'Dpi\Graph\Bridge\Drupal as Bridge',
            ],
        ],
        'Graph/license_header' => true,
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'native_function_invocation' => false,
        'native_constant_invocation' => true,
        // strictness and types
        'strict_comparison' => true,
        'void_return' => true,
        'phpdoc_to_param_type' => true,
        'phpdoc_to_return_type' => true,
        'phpdoc_to_property_type' => true,
        'date_time_immutable' => true,
        'no_redundant_readonly_property' => true,
        // modern syntax
        'ternary_to_null_coalescing' => true,
        'assign_null_coalescing_to_coalesce_equal' => true,
        'list_syntax' => true,
        'octal_notation' => true,
        'use_arrow_functions' => true,
        'heredoc_to_nowdoc' => true,
        'explicit_string_variable' => true,
        'regular_callable_call' => true,
        'attribute_empty_parentheses' => true,
        // simplification
        'no_superfluous_elseif' => true,
        'simplified_if_return' => true,
        'simplified_null_return' => true,
        'combine_consecutive_issets' => true,
        'combine_consecutive_unsets' => true,
        'yield_from_array_to_yields' => true,
        'return_to_yield_from' => true,
        // PHPUnit
        'php_unit_attributes' => true,
        'php_unit_dedicate_assert' => true,
        'php_unit_expectation' => true,
        'php_unit_data_provider_static' => true,
        'php_unit_data_provider_return_type' => true,
        'php_unit_test_case_static_method_calls' => ['call_type' => 'self'],
        // phpdoc
        'phpdoc_no_duplicate_types' => true,
        'phpdoc_no_empty_return' => true,
        'phpdoc_param_order' => true,
        'phpdoc_tag_casing' => true,
        'phpdoc_order_by_value' => true,
        'concat_space' => ['spacing' => 'one'],
        'global_namespace_import' => false,
        'declare_strict_types' => true,
        'phpdoc_align' => false,
        'phpdoc_line_span' => ['method' => 'multi'],
        'strict_param' => true,
        'ordered_imports' => true,
        'increment_style' => false,
        'single_space_around_construct' => [
            'constructs_followed_by_a_single_space' => [
                'abstract', 'as', 'attribute', 'break', 'case', 'catch', 'class', 'comment', 'const', 'const_import',
                'continue', 'do', 'echo', 'else', 'elseif', 'enum', 'extends', 'final', 'finally', 'for', 'foreach',
                'function', 'function_import', 'global', 'goto', 'if', 'implements', 'include', 'include_once',
                'instanceof', 'insteadof', 'interface', 'match', 'named_argument', 'namespace', 'new',
                'open_tag_with_echo', 'php_doc', 'php_open', 'print', 'private', 'private_set', 'protected',
                'protected_set', 'public', 'public_set', 'readonly', 'require', 'require_once', 'return', 'static',
                'switch', 'throw', 'trait', 'try', 'type_colon', 'use', 'use_lambda', 'use_trait', 'var', 'while',
                'yield', 'yield_from',
            ],
        ],
        'multiline_promoted_properties' => [
            'minimum_number_of_parameters' => 1,
        ],
        'trailing_comma_in_multiline' => [
            'elements' => ['arguments', 'array_destructuring', 'arrays', 'match', 'parameters'],
        ],
    ]);

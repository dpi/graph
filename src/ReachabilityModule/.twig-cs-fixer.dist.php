<?php

declare(strict_types=1);

use Drupal\Core\Template\TwigTransTokenParser;
use Symfony\Component\Finder\Finder;
use TwigCsFixer\Config\Config;
use TwigCsFixer\Rules\Variable\VariableNameRule;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\TwigCsFixer;

/**
 * Lints the module templates with the twig-cs-fixer standard.
 *
 * Run from frameworks/drupal, where Drupal core and twig-cs-fixer are installed:
 * `vendor/bin/twig-cs-fixer lint --config=web/modules/custom/reachability/.twig-cs-fixer.dist.php`.
 */
$ruleset = (new Ruleset())
  ->addStandard(new TwigCsFixer())
  // Pinto binds the promoted properties of an object as template variables, so variable names are camelCase.
  ->overrideRule(new VariableNameRule(case: VariableNameRule::CAMEL_CASE));

return (new Config())
  ->setRuleset($ruleset)
  ->setFinder(Finder::create()->in(__DIR__ . '/templates')->name('*.twig'))
  // Drupal's {% trans %} tag, with {% plural %}.
  ->addTokenParser(new TwigTransTokenParser())
  ->setCacheFile(NULL);

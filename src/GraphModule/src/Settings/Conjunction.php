<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

/**
 * How the conditions of a preset are joined.
 *
 * With AND, a node must match every condition. With OR, a node must match at least one condition (PresetConditions).
 */
enum Conjunction: string {

  case And = 'and';
  case Or = 'or';

}

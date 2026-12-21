<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A block of the Graph tab, placed in the preset layout (GraphTabLayout).
 */
enum GraphTabBlock: string {

  case Map = 'map';
  case UsedBy = 'used-by';
  case Uses = 'uses';
  case NodeProperties = 'node-properties';
  case EdgePropertiesOut = 'edge-properties-out';
  case EdgePropertiesIn = 'edge-properties-in';

  /**
   * Gets the label of the block.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Map => new TranslatableMarkup('Map'),
      self::UsedBy => new TranslatableMarkup('Used by'),
      self::Uses => new TranslatableMarkup('Uses'),
      self::NodeProperties => new TranslatableMarkup('Node properties'),
      self::EdgePropertiesOut => new TranslatableMarkup('Edge properties out'),
      self::EdgePropertiesIn => new TranslatableMarkup('Edge properties in'),
    };
  }

}

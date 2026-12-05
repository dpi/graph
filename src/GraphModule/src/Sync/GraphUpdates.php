<?php

declare(strict_types=1);

namespace Drupal\graph\Sync;

/**
 * How a graph (Graph) is kept up to date as content changes.
 */
enum GraphUpdates: string {

  // Seeded, the same as Seed. Between seeds, each content entity is synced once saved (EntityGraphSync), which needs
  // content in the graph sources (`drupal-entities`). Menus, the block layout and files on disk still change only when
  // seeded.
  case Live = 'live';

  // Only a seed (`graph:seed`) changes the graph.
  case Seed = 'seed';

}

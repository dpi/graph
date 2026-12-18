<?php

declare(strict_types=1);

namespace Drupal\reachability\Settings;

/**
 * How the label of a Reachability tab shows the status of the last fetch of the URL (ReachabilityLocalTask).
 *
 * The label shows one of:
 * - no status: "Reachability".
 * - the status as text: "Reachability (404)".
 * - an icon of the class of the status, such as a tick for a success (2xx).
 */
enum ReachabilityTabStatus: string {

  case Off = 'off';
  case Text = 'text';
  case Icon = 'icon';

}

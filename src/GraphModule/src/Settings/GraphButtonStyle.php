<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

/**
 * How the module buttons show what they do.
 *
 * A button shows an icon, a text label, or both, like a toolbar style.
 * With icons only, screen readers still read the label, and the button tooltip shows the label.
 * The label is also shown with the keyboard shortcuts while Ctrl (Cmd on a Mac) is held down.
 */
enum GraphButtonStyle: string {

  case Icon = 'icon';
  case Text = 'text';
  case IconText = 'icon-text';

}

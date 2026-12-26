<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

/**
 * The settings of a source for one namespace of a connection.
 *
 * SourceSettingsSerializer converts the settings to and from the array that
 * config stores. Each property of the class is a key of the array. The
 * constructor is public, and every constructor argument has a default, so the
 * default settings are made from an empty array.
 */
interface SourceSettingsInterface
{
}

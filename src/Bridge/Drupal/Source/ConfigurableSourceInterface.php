<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Dpi\Graph\Source;

/**
 * A source that has settings for each namespace of a connection.
 *
 * The source names the class of the settings. Code that has the class of the
 * source then gets the settings as an object of that class. For example,
 * MenuGraphSource names MenuSettings.
 *
 * @template TSettings of SourceSettingsInterface
 */
interface ConfigurableSourceInterface extends Source\GraphSourceInterface
{
    /**
     * Gets the class of the settings of the source.
     *
     * @return class-string<TSettings>
     */
    public static function settingsClass(): string;
}

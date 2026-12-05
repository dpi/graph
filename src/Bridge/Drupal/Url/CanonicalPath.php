<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Url;

use Drupal\Core\Entity\EntityInterface;

/**
 * The path of the page of an entity, as Drupal routes the page.
 *
 * For example, `/node/12` or `/taxonomy/term/3`. The path is the route of the
 * entity canonical link template, with no alias.
 *
 * An entity with no canonical page, such as a paragraph, has no path. An entity
 * whose route does not exist has no path. A redirect (Redirect module) has no
 * path, since the canonical route of a redirect is the edit form, not a page.
 *
 * @internal
 */
final class CanonicalPath
{
    public static function of(EntityInterface $entity): ?string
    {
        if ($entity->isNew() || !$entity->hasLinkTemplate('canonical') || 'redirect' === $entity->getEntityTypeId()) {
            return null;
        }
        try {
            $url = $entity->toUrl('canonical');

            return $url->isRouted() ? '/' . $url->getInternalPath() : null;
        } catch (\Exception) {
            return null;
        }
    }
}

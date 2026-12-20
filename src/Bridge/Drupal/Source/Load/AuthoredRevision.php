<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Load;

use Dpi\Graph\Id;

/**
 * A loaded revision, whose history is looked up once for the whole chunk.
 *
 * The history says who made each earlier revision, in each language.
 *
 * @internal
 */
final readonly class AuthoredRevision
{
    /**
     * @param Id\NodeId $from
     *   the entity node id
     * @param array<string, string> $languages
     *   the translation that each language reads
     *   (CollectRevisionEvent::translations()). A langcode, or
     *   EdgeSet::LANGCODE_ALL, => the langcode of the translation.
     * @param list<string> $latest
     *   the keys of $languages in which the revision is latest
     * @param list<string> $forward
     *   the keys of $languages in which the revision is forward
     */
    public function __construct(
        public Id\NodeId $from,
        public int|string $id,
        public int|string $revisionId,
        public array $languages,
        public bool $default,
        public array $latest,
        public bool $past = false,
        public array $forward = [],
    ) {
    }
}

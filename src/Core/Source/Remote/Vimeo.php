<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Remote;

/**
 * Recognises a Vimeo video in every Vimeo URL form: `vimeo.com/ID` (or
 * `www.vimeo.com/ID`), a video in
 * a channel (`/channels/NAME/ID`), in a group (`/groups/NAME/videos/ID`), in an
 * album or showcase (`/album/N/video/ID`, `/showcase/N/video/ID`), and the
 * player URL `player.vimeo.com/video/ID`.
 *
 * An unlisted video keeps the access hash (`vimeo.com/ID/HASH`, or the player
 * `?h=HASH`). The rest of the URL is removed.
 *
 * The canonical URL is `https://vimeo.com/ID` or `https://vimeo.com/ID/HASH`,
 * and the resource id is `ID` or `ID:HASH`. A profile, a channel or a showcase
 * is not a video.
 */
final class Vimeo implements RemoteProviderInterface
{
    public const PROVIDER = 'vimeo';

    private const ID = '/^\d+$/';

    private const HASH = '/^[0-9a-f]+$/';

    public function resource(RemoteUrl $url): ?RemoteResource
    {
        $s = $url->segments;
        [$id, $hash] = match (true) {
            $url->isHost(['player.vimeo.com']) => 'video' === ($s[0] ?? null) && 2 <= count($s) ? [$s[1], $s[2] ?? $url->param('h')] : [null, null],
            !$url->isHost(['vimeo.com', 'www.vimeo.com']) => [null, null],
            1 <= count($s) && count($s) <= 2 && 1 === preg_match(self::ID, $s[0]) => [$s[0], $s[1] ?? null],
            3 === count($s) && 'channels' === $s[0] => [$s[2], null],
            4 === count($s) && 'groups' === $s[0] && 'videos' === $s[2] => [$s[3], null],
            4 === count($s) && in_array($s[0], ['album', 'showcase'], true) && 'video' === $s[2] => [$s[3], null],
            default => [null, null],
        };
        if (null === $id || 1 !== preg_match(self::ID, $id)) {
            return null;
        }
        if (null !== $hash && 1 !== preg_match(self::HASH, $hash)) {
            $hash = null;
        }

        return null === $hash
            ? new RemoteResource(self::PROVIDER, $id, 'https://vimeo.com/' . $id)
            : new RemoteResource(self::PROVIDER, $id . ':' . $hash, 'https://vimeo.com/' . $id . '/' . $hash);
    }
}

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
 * Recognises a YouTube video in every YouTube URL form: `youtu.be/ID`,
 * `youtube.com/watch?v=ID`, `/embed/ID`, `/shorts/ID`, `/live/ID`, `/v/ID` and
 * `/e/ID`, on `youtube.com`, `www.`, `m.` and `music.youtube.com`, and on
 * `youtube-nocookie.com` and `www.youtube-nocookie.com`.
 *
 * The rest of the URL (the time `t`, the share id `si`, the playlist `list`,
 * `feature`, `pp`...) is removed.
 *
 * The canonical URL is `https://www.youtube.com/watch?v=ID`. A channel, a
 * playlist without a video, or a search is not a video.
 */
final class YouTube implements RemoteProviderInterface
{
    public const PROVIDER = 'youtube';

    private const ID = '/^[A-Za-z0-9_-]{11}$/';

    private const HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

    /**
     * The first path segments before the video id.
     */
    private const PREFIXES = ['embed', 'shorts', 'live', 'v', 'e'];

    public function resource(RemoteUrl $url): ?RemoteResource
    {
        $id = match (true) {
            $url->isHost(['youtu.be']) => $url->segments[0] ?? null,
            !$url->isHost(self::HOSTS) => null,
            ['watch'] === $url->segments => $url->param('v'),
            2 === count($url->segments) && in_array($url->segments[0], self::PREFIXES, true) => $url->segments[1],
            default => null,
        };

        return null !== $id && 1 === preg_match(self::ID, $id)
            ? new RemoteResource(self::PROVIDER, $id, 'https://www.youtube.com/watch?v=' . $id)
            : null;
    }
}

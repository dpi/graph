<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Html;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Html\HtmlUrlEmbeds::class)]
final class HtmlUrlEmbedsTest extends TestCase
{
    private const HTML = <<<'HTML'
        <p>Watch the talks at https://example.org/plain.</p>
        <drupal-url data-embed-button="url" data-embed-url="https://youtu.be/dQw4w9WgXcQ?t=42&amp;si=abc" data-url-provider="YouTube"></drupal-url>
        <drupal-url data-embed-url=" https://vimeo.com/76979871 "></drupal-url>
        <drupal-url data-embed-url="https://vimeo.com/76979871"></drupal-url>
        <drupal-url data-embed-url=""></drupal-url>
        <drupal-url></drupal-url>
        <figure class="media"><oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed></figure>
        <oembed>https://example.org/no-attribute</oembed>
        HTML;

    /**
     * Tests that the URLs of the URL Embed elements are listed once, decoded.
     */
    public function testDrupalUrl(): void
    {
        self::assertSame(
            ['https://youtu.be/dQw4w9WgXcQ?t=42&si=abc', 'https://vimeo.com/76979871'],
            Bridge\Html\HtmlUrlEmbeds::drupalUrl(self::HTML),
        );
    }

    /**
     * Tests that only an oembed element with a `url` attribute has a URL.
     */
    public function testOembed(): void
    {
        self::assertSame(['https://www.youtube.com/watch?v=dQw4w9WgXcQ'], Bridge\Html\HtmlUrlEmbeds::oembed(self::HTML));
    }

    /**
     * Tests that HTML without an embed element has no URL.
     */
    public function testNoEmbeds(): void
    {
        self::assertSame([], Bridge\Html\HtmlUrlEmbeds::drupalUrl('<p><a href="https://example.org/">A link</a></p>'));
        self::assertSame([], Bridge\Html\HtmlUrlEmbeds::oembed('Plain text'));
    }
}

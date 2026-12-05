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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Html\HtmlUrls::class)]
final class HtmlUrlsTest extends TestCase
{
    /**
     * Every attribute that loads or links to a URL.
     */
    public function testAttributes(): void
    {
        $html = <<<'HTML'
            <p>See <a href="/sites/default/files/2026/report.pdf?v=2#page=3">the report</a>.</p>
            <img src="/sites/default/files/hero.jpg" srcset="/sites/default/files/hero-640.jpg 640w, /sites/default/files/hero-1280.jpg 1280w" alt="">
            <picture><source srcset="/sites/default/files/hero.webp" type="image/webp"></picture>
            <video src="/sites/default/files/clip.mp4" poster="/sites/default/files/clip.jpg"><track src="/sites/default/files/clip.vtt"></video>
            <audio src="/system/files/talk.mp3"></audio>
            <object data="/sites/default/files/plan.svg"></object>
            <map><area href="/sites/default/files/map.pdf"></map>
            HTML;

        self::assertSame([
            '/sites/default/files/2026/report.pdf?v=2#page=3',
            '/sites/default/files/hero.jpg',
            '/sites/default/files/hero-640.jpg',
            '/sites/default/files/hero-1280.jpg',
            '/sites/default/files/hero.webp',
            '/sites/default/files/clip.mp4',
            '/sites/default/files/clip.jpg',
            '/sites/default/files/clip.vtt',
            '/system/files/talk.mp3',
            '/sites/default/files/plan.svg',
            '/sites/default/files/map.pdf',
        ], Bridge\Html\HtmlUrls::of($html));
    }

    /**
     * Entities are decoded, and each URL is listed once.
     */
    public function testDecodedOnce(): void
    {
        self::assertSame(
            ['/sites/default/files/a&b.jpg', '/sites/default/files/caf%C3%A9.jpg'],
            Bridge\Html\HtmlUrls::of('<img src="/sites/default/files/a&amp;b.jpg"><img src=" /sites/default/files/caf%C3%A9.jpg "><a href="/sites/default/files/a&amp;b.jpg">again</a>'),
        );
    }

    /**
     * Text without tags has no URLs.
     */
    public function testNoTags(): void
    {
        self::assertSame([], Bridge\Html\HtmlUrls::of('/sites/default/files/hero.jpg'));
        self::assertSame([], Bridge\Html\HtmlUrls::of(''));
        self::assertSame([], Bridge\Html\HtmlUrls::of('<p>No links</p><a name="anchor"></a><img alt="">'));
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>}>
     */
    public static function srcsets(): iterable
    {
        yield 'one' => ['a.jpg', ['a.jpg']];
        yield 'descriptors' => ['a.jpg 1x, b.jpg 2x', ['a.jpg', 'b.jpg']];
        yield 'no space after the comma' => ['a.jpg 1x,b.jpg 2x', ['a.jpg', 'b.jpg']];
        yield 'a comma in a url' => ['/img/w_100,h_50/a.jpg 100w, /img/w_200,h_100/a.jpg 200w', ['/img/w_100,h_50/a.jpg', '/img/w_200,h_100/a.jpg']];
        yield 'a url ending in a comma has no descriptors' => ['a.jpg,b.jpg 2x', ['a.jpg,b.jpg']];
        yield 'trailing comma, no descriptor' => ['a.jpg, b.jpg', ['a.jpg', 'b.jpg']];
        yield 'whitespace and stray commas' => ["  ,a.jpg\n 640w ,  , b.jpg  ", ['a.jpg', 'b.jpg']];
        yield 'empty' => ['  ', []];
    }

    /**
     * @param list<string> $urls
     */
    #[DataProvider('srcsets')]
    public function testSrcset(string $srcset, array $urls): void
    {
        self::assertSame($urls, Bridge\Html\HtmlUrls::srcset($srcset));
    }

    /**
     * The edge cases that link checkers have met over the years.
     *
     * The link checkers are W3C Link Checker, LinkChecker, lychee,
     * html-proofer, muffet and broken-link-checker.
     *
     * Each case is pinned as handled now. Where the handling differs from a
     * browser or the URL standard, a `Gap:` comment says so. Only reserved
     * names are used: `example.com`, `.org`, `.net`, `.test`, `.example`,
     * 192.0.2.0/24 and 2001:db8::/32.
     *
     * @return iterable<string, array{0: string, 1: list<string>}>
     */
    public static function edgeCases(): iterable
    {
        yield 'upper case tags and attributes' => ['<A HREF="/upper">x</A>', ['/upper']];
        yield 'unquoted and single quoted' => ['<a href=/unquoted>x</a><a href=\'/single\'>y</a>', ['/unquoted', '/single']];
        yield 'numeric entities' => ['<a href="&#x2F;docs&#47;guide">x</a>', ['/docs/guide']];
        yield 'an entity name in a query, without its semicolon' => ['<a href="/search?q=1&copy=2">x</a>', ['/search?q=1&copy=2']];
        yield 'whitespace around' => ["<a href=\"\t/padded\n\">x</a>", ['/padded']];
        // Gap: the URL standard drops a tab or newline anywhere in a URL. Here
        // the character is kept, and parse_url() turns the character into `_`.
        yield 'a newline inside' => ["<a href=\"/news/\n2026\">x</a>", ["/news/\n2026"]];
        yield 'empty, blank, or no value' => ['<a href="">x</a><a href="  ">y</a><a href>z</a>', []];
        yield 'fragments' => ['<a href="#">x</a><a href="#section-2">y</a>', ['#', '#section-2']];
        yield 'other schemes, as written' => [
            '<a href="mailto:info@example.org">m</a><a href="tel:+1-555-0100">t</a><a href="javascript:void(0)">j</a><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">',
            ['mailto:info@example.org', 'tel:+1-555-0100', 'javascript:void(0)', 'data:image/gif;base64,R0lGODlhAQABAAAAACw='],
        ];
        yield 'a data uri in a srcset' => ['<img srcset="data:image/png;base64,iVBORw0KGgo=, /a.png 2x">', ['data:image/png;base64,iVBORw0KGgo=', '/a.png']];
        yield 'unicode and spaces, unencoded' => ['<a href="/café/ménu">x</a><a href="https://bücher.example/">y</a><a href="/my file.pdf">z</a>', ['/café/ménu', 'https://bücher.example/', '/my file.pdf']];
        yield 'the first of a repeated attribute' => ['<a href="/first" href="/second">x</a>', ['/first']];
        yield 'an unclosed quote swallows what follows, as in a browser' => ['<a href="/unclosed>x</a><a href="/after">y</a>', ['/unclosed>x</a><a href=']];
        yield 'object and embed' => ['<object data="/plan.svg"><param name="movie" value="/plan.swf"></object><embed src="/clip.swf">', ['/plan.svg', '/clip.swf']];
        yield 'noscript is read' => ['<noscript><img src="/pixel.gif"></noscript>', ['/pixel.gif']];
        yield 'svg href, not xlink:href' => ['<svg><use href="/icons.svg#a"></use><use xlink:href="/icons.svg#b"></use><a href="/svg-link"><text>x</text></a></svg>', ['/icons.svg#a', '/svg-link']];
        // Gap: a relative link is relative to `<base href>`, which is listed as
        // though `<base href>` were a link itself.
        yield 'base href' => ['<base href="https://cdn.example.net/"><a href="page">x</a>', ['https://cdn.example.net/', 'page']];
        // Gap: a resource hint names an origin to connect to, not a page. Link
        // checkers skip resource hints.
        yield 'resource hints' => [
            '<link rel="preconnect" href="https://fonts.example.net"><link rel="dns-prefetch" href="//static.example.net"><link rel="stylesheet" href="/theme.css">',
            ['https://fonts.example.net', '//static.example.net', '/theme.css'],
        ];

        yield 'not in a comment' => ['<!-- <a href="/hidden">x</a> --><a href="/shown">y</a>', ['/shown']];
        yield 'not in a template' => ['<template><a href="/in-template">x</a></template>', []];
        yield 'not in a script' => ['<script>const link = "<a href=\'/in-script\'>";</script>', []];
        yield 'not in srcdoc' => ['<iframe srcdoc="<a href=&quot;/in-srcdoc&quot;>x</a>"></iframe>', []];
        yield 'not in text' => ['<p>Visit https://example.org/plain or www.example.org.</p>', []];
        yield 'not lazy loading attributes' => ['<img data-src="/lazy.jpg" src="/placeholder.gif">', ['/placeholder.gif']];
        yield 'not a meta refresh' => ['<meta http-equiv="refresh" content="0; url=https://example.org/moved">', []];
        yield 'not form actions or citations' => ['<form action="/submit"></form><blockquote cite="https://example.org/source"></blockquote>', []];
        yield 'not inline styles' => ['<div style="background: url(/bg.png)"></div>', []];
    }

    /**
     * @param list<string> $urls
     */
    #[DataProvider('edgeCases')]
    public function testEdgeCase(string $html, array $urls): void
    {
        self::assertSame($urls, Bridge\Html\HtmlUrls::of($html));
    }
}

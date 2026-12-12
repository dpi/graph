<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\File;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\File\S3fsSchemes::class)]
final class S3fsSchemesTest extends TestCase
{
    /**
     * Without public or private files in S3, `s3` is the whole bucket and
     * hides nothing.
     */
    public function testBucket(): void
    {
        $schemes = Bridge\File\S3fsSchemes::of(['s3'], []);

        self::assertSame(['s3' => ''], $schemes->prefixes);
        self::assertSame([], $schemes->hidden('s3'));
        self::assertSame([], $schemes->hidden('public'));
    }

    /**
     * The public and private files are in the default folders, which `s3`
     * hides.
     */
    public function testPublicAndPrivate(): void
    {
        $schemes = Bridge\File\S3fsSchemes::of(['public', 'private', 's3'], ['public_folder' => '', 'private_folder' => '']);

        self::assertSame(['public' => 's3fs-public', 'private' => 's3fs-private', 's3' => ''], $schemes->prefixes);
        self::assertSame(['s3fs-public', 's3fs-private'], $schemes->hidden('s3'));
        self::assertSame([], $schemes->hidden('public'));
        self::assertSame([], $schemes->hidden('private'));
    }

    /**
     * Every folder is in the root folder, with the slashes trimmed.
     */
    public function testRootFolder(): void
    {
        $schemes = Bridge\File\S3fsSchemes::of(['public', 's3'], ['root_folder' => '/site/', 'public_folder' => 'files/']);

        self::assertSame(['public' => 'site/files', 's3' => 'site'], $schemes->prefixes);
        self::assertSame(['files'], $schemes->hidden('s3'));
    }

    /**
     * A private folder inside the public folder is hidden from `public`.
     */
    public function testNested(): void
    {
        $schemes = Bridge\File\S3fsSchemes::of(['public', 'private', 's3'], ['public_folder' => 'files', 'private_folder' => 'files/private']);

        self::assertSame(['private'], $schemes->hidden('public'));
        self::assertSame([], $schemes->hidden('private'));
        self::assertSame(['files', 'files/private'], $schemes->hidden('s3'));
    }

    /**
     * A site without s3fs has no s3fs schemes.
     */
    public function testNone(): void
    {
        $schemes = Bridge\File\S3fsSchemes::of([], ['bucket' => 'bucket']);

        self::assertSame([], $schemes->prefixes);
        self::assertSame([], $schemes->hidden('public'));
    }
}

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

#[CoversClass(Bridge\Html\FieldHtml::class)]
final class FieldHtmlTest extends TestCase
{
    public function testConstruct(): void
    {
        $field = new Bridge\Field\TextField('body', true, ['value', 'summary']);
        $html = new Bridge\Html\FieldHtml(
            field: $field,
            langcode: 'en',
            html: '<p>Hello</p>',
        );

        self::assertSame($field, $html->field);
        self::assertSame('en', $html->langcode);
        self::assertSame('<p>Hello</p>', $html->html);
    }
}

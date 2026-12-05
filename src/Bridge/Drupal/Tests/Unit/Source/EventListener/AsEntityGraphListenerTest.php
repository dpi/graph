<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\EventListener\AsEntityGraphListener::class)]
final class AsEntityGraphListenerTest extends TestCase
{
    /**
     * Each listener is described.
     */
    public function testDescribed(): void
    {
        foreach (Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES as $class) {
            self::assertNotEmpty(Bridge\Source\EventListener\AsEntityGraphListener::of($class)?->description, $class);
        }

        self::assertSame(['dom'], Bridge\Source\EventListener\AsEntityGraphListener::of(Bridge\Source\EventListener\MediaEmbedListener::class)?->extensions);
        self::assertSame(['text', 'media'], Bridge\Source\EventListener\AsEntityGraphListener::of(Bridge\Source\EventListener\MediaEmbedListener::class)?->modules);
        self::assertSame('drupal/dynamic_entity_reference', Bridge\Source\EventListener\AsEntityGraphListener::of(Bridge\Source\EventListener\ReferenceFieldListener::class)?->integrations['dynamic_entity_reference']);
    }

    /**
     * A new graph enables the defaults.
     */
    public function testDefaults(): void
    {
        self::assertTrue(Bridge\Source\EventListener\AsEntityGraphListener::of(Bridge\Source\EventListener\MediaEmbedListener::class)?->enabledByDefault);
        self::assertFalse(Bridge\Source\EventListener\AsEntityGraphListener::of(Bridge\Source\EventListener\EntityDisplayConfigListener::class)?->enabledByDefault);

        self::assertContains(Bridge\Source\EventListener\MediaEmbedListener::ID, Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault());
        self::assertNotContains(Bridge\Source\EventListener\EntityDisplayConfigListener::ID, Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault());
    }

    /**
     * A class without the attribute is not described.
     */
    public function testNoAttribute(): void
    {
        self::assertNull(Bridge\Source\EventListener\AsEntityGraphListener::of(self::class));
    }

    /**
     * What is missing is listed.
     */
    public function testMissing(): void
    {
        $attribute = new Bridge\Source\EventListener\AsEntityGraphListener(
            description: 'Test',
            packages: ['phpunit/phpunit', 'acme/absent'],
            extensions: ['json', 'not_an_extension'],
        );

        self::assertSame(['acme/absent', 'ext-not_an_extension'], $attribute->missing());
        self::assertSame([], (new Bridge\Source\EventListener\AsEntityGraphListener(description: 'Test'))->missing());
        self::assertTrue(Bridge\Source\EventListener\AsEntityGraphListener::installed('phpunit/phpunit'));
        self::assertFalse(Bridge\Source\EventListener\AsEntityGraphListener::installed('acme/absent'));
    }
}

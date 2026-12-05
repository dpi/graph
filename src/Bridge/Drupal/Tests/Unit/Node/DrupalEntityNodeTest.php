<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Node;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Node\DrupalEntityNode::class)]
final class DrupalEntityNodeTest extends TestCase
{
    /**
     * Ids are the entity type and id.
     */
    public function testId(): void
    {
        self::assertSame('drupal:entity:node:12', Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('node', 12))->value);
        self::assertSame(Bridge\Entity\EntityId::of('node', 12), Bridge\Node\DrupalEntityNode::parse(Id\NodeId::of('drupal:entity:node:12')));
    }

    /**
     * An id needs the prefix, a type and a value.
     */
    public function testIdIncomplete(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Bridge\Node\DrupalEntityNode::parse(Id\NodeId::of('drupal:entity:node'));
    }

    /**
     * An id needs the prefix.
     */
    public function testIdNoPrefix(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Bridge\Node\DrupalEntityNode::parse(Id\NodeId::of('node:12'));
    }

    /**
     * Langcodes become property names.
     */
    public function testLangcodes(): void
    {
        self::assertSame('zh_hans', Bridge\Node\DrupalEntityNode::langKey('zh-hans'));
        self::assertSame('pt_br', Bridge\Node\DrupalEntityNode::langKey('pt-BR'));
    }
}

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
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Node\DrupalNodeFactory::class)]
final class DrupalNodeFactoryTest extends TestCase
{
    /**
     * An added class is asked first.
     */
    public function testAddedClassFirst(): void
    {
        $factory = new Bridge\Node\DrupalNodeFactory();
        // a plain Node applies to every node, so with a plain Node asked first,
        // every node is plain
        $factory->addNodeClass(Node\Node::class);
        $factory->addNodeClass(Node\Node::class);

        self::assertInstanceOf(Node\Node::class, $factory->create(Id\NodeId::of('drupal:entity:node:12'), Props\NodeProps::of())->node);
    }

    /**
     * An added class is a node class.
     */
    public function testAddedClassNotNode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore argument.type
        (new Bridge\Node\DrupalNodeFactory())->addNodeClass(\stdClass::class);
    }

    /**
     * The node of an entity is a DrupalEntityNode.
     */
    public function testEntityNode(): void
    {
        $created = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of('drupal:entity:node:12'), Props\NodeProps::of(['type' => 'node', 'bundle' => 'page']));
        $node = $created->node;

        self::assertInstanceOf(Bridge\Node\DrupalEntityNode::class, $node);
        self::assertSame('drupal:entity:node:12', $node->id()->value);
        self::assertSame(['type' => 'node', 'bundle' => 'page'], $created->props->toArray());
    }

    /**
     * The node of a section is a LayoutSectionNode.
     */
    public function testSectionNode(): void
    {
        $created = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of('drupal:section:node:12:3'), Props\NodeProps::of(['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE]));
        $node = $created->node;

        self::assertInstanceOf(Bridge\Node\LayoutSectionNode::class, $node);
        self::assertSame('drupal:section:node:12:3', $node->id()->value);
        self::assertSame(['node', '12', 3], [$node->drupalEntity->entityTypeId, $node->drupalEntity->id, $node->delta]);
        self::assertSame(['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE], $created->props->toArray());
    }

    /**
     * The node of a file is a LocalFileNode.
     */
    public function testFileNode(): void
    {
        $created = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of('file:local:private:0123abcd'), Props\NodeProps::of(['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'private', 'path' => '2026/hero.jpg']));
        $node = $created->node;

        self::assertInstanceOf(Source\FileSystem\LocalFileNode::class, $node);
        self::assertSame('file:local:private:0123abcd', $node->id()->value);
        self::assertSame('private://2026/hero.jpg', (string) $node->uri());
        self::assertSame(['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'private', 'path' => '2026/hero.jpg'], $created->props->toArray());
    }

    /**
     * The node of a plugin is a PluginDefinitionNode.
     */
    public function testPluginNode(): void
    {
        $created = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of('drupal:plugin-definition:field.formatter:text_default'), Props\NodeProps::of(['type' => Bridge\Node\PluginDefinitionNode::NODE_TYPE]));
        $node = $created->node;

        self::assertInstanceOf(Bridge\Node\PluginDefinitionNode::class, $node);
        self::assertSame(['field.formatter', 'text_default'], [$node->pluginType, $node->pluginId]);
        self::assertSame('drupal:plugin-definition:field.formatter:text_default', $node->id()->value);
    }

    /**
     * The node of a display mode is a DisplayModeNode.
     */
    public function testDisplayModeNode(): void
    {
        $created = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of('drupal:display-mode:form:node:default'), Props\NodeProps::of(['type' => Bridge\Node\DisplayModeNode::NODE_TYPE]));
        $node = $created->node;

        self::assertInstanceOf(Bridge\Node\DisplayModeNode::class, $node);
        self::assertSame([Bridge\Entity\DisplayContext::Form, 'node', 'default'], [$node->context, $node->targetEntityTypeId, $node->mode]);
        self::assertSame(
            ['type' => Bridge\Node\DisplayModeNode::NODE_TYPE, 'kind' => 'entity', 'context' => 'view', 'targetEntityType' => 'node', 'mode' => 'teaser', 'label' => 'Teaser'],
            Bridge\Node\DisplayModeNode::of(Bridge\Entity\DisplayContext::View, 'node', 'teaser', 'Teaser')->props()->toArray(),
        );
    }

    /**
     * The node of a display mode needs a context.
     */
    public function testDisplayModeNodeNoContext(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Bridge\Node\DisplayModeNode::fromStored(Id\NodeId::of('drupal:display-mode:print:node:default'), Props\NodeProps::of());
    }

    /**
     * A plugin id may have colons.
     */
    public function testPluginIdColons(): void
    {
        $node = Bridge\Node\PluginDefinitionNode::fromStored(Id\NodeId::of('drupal:plugin-definition:block:system_menu_block:main'), Props\NodeProps::of());

        self::assertSame(['block', 'system_menu_block:main'], [$node->pluginType, $node->pluginId]);
    }

    /**
     * The props of a plugin come from the plugin definition.
     */
    public function testPluginProps(): void
    {
        $label = new class implements \Stringable {
            public function __toString(): string
            {
                return 'Textfield';
            }
        };

        self::assertSame(
            ['type' => Bridge\Node\PluginDefinitionNode::NODE_TYPE, 'kind' => 'entity', 'pluginType' => 'field.widget', 'pluginId' => 'string_textfield', 'provider' => 'core', 'label' => 'Textfield'],
            Bridge\Node\PluginDefinitionNode::of('field.widget', 'string_textfield', ['provider' => 'core', 'label' => $label])->props()->toArray(),
        );
        // a plugin whose definition is removed has neither a provider nor a
        // label
        self::assertSame(['type', 'kind', 'pluginType', 'pluginId'], array_keys(Bridge\Node\PluginDefinitionNode::of('field.widget', 'gone')->props()->toArray()));
    }

    /**
     * An entity id may have colons in the node of a section.
     */
    public function testSectionNodeIdColons(): void
    {
        $node = Bridge\Node\LayoutSectionNode::fromStored(Id\NodeId::of('drupal:section:config_thing:a:b:0'), Props\NodeProps::of());

        self::assertSame(['config_thing', 'a:b', 0], [$node->drupalEntity->entityTypeId, $node->drupalEntity->id, $node->delta]);
    }

    /**
     * The node of a section needs a delta.
     */
    public function testSectionNodeNoDelta(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Bridge\Node\LayoutSectionNode::fromStored(Id\NodeId::of('drupal:section:node:12'), Props\NodeProps::of());
    }

    /**
     * Any other node is a plain node.
     */
    public function testOtherNode(): void
    {
        $created = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of('LON'), Props\NodeProps::of(['name' => 'London']));
        $node = $created->node;

        self::assertSame(Node\Node::class, $node::class);
        self::assertSame('LON', $node->id()->value);
        self::assertSame(['name' => 'London'], $created->props->toArray());
    }
}

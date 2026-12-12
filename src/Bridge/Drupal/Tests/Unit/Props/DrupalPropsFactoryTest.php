<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Props;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Props\DrupalPropsFactory::class)]
final class DrupalPropsFactoryTest extends TestCase
{
    /**
     * A stored node of each class that DrupalNodeFactory builds, with the
     * expected props class.
     *
     * The props class is the class that the props factory gives the node props.
     *
     * @return iterable<string, array{0: string, 1: array<string, mixed>, 2: class-string<Node\NodeInterface>, 3: class-string<Props\NodePropsInterface>}>
     */
    public static function nodes(): iterable
    {
        $url = 'https://example.com/about';
        $remote = Source\Remote\RemoteNode::of(new Source\Remote\RemoteResource('youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'));

        yield 'an entity' => ['drupal:entity:node:12', ['type' => 'node', 'entityType' => 'node', 'entityId' => '12', 'bundle' => 'page'], Bridge\Node\DrupalEntityNode::class, Bridge\Props\EntityNodeProps::class];
        yield 'a config entity' => ['drupal:config:node_type:page', ['type' => 'node_type'], Bridge\Node\DrupalConfigEntityNode::class, Bridge\Props\ConfigEntityNodeProps::class];
        yield 'a layout section' => ['drupal:section:node:12:3', ['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE], Bridge\Node\LayoutSectionNode::class, Bridge\Props\LayoutSectionNodeProps::class];
        yield 'a menu link' => ['drupal:menu-link:system.admin', ['type' => 'menu_link'], Bridge\Node\MenuLinkNode::class, Bridge\Props\MenuLinkNodeProps::class];
        yield 'a theme region' => ['drupal:region:olivero:header', ['type' => 'region'], Bridge\Node\ThemeRegionNode::class, Bridge\Props\ThemeRegionNodeProps::class];
        yield 'a plugin definition' => ['drupal:plugin-definition:field.formatter:text_default', ['type' => Bridge\Node\PluginDefinitionNode::NODE_TYPE], Bridge\Node\PluginDefinitionNode::class, Bridge\Props\PluginDefinitionNodeProps::class];
        yield 'a display mode' => ['drupal:display-mode:form:node:default', ['type' => Bridge\Node\DisplayModeNode::NODE_TYPE], Bridge\Node\DisplayModeNode::class, Bridge\Props\DisplayModeNodeProps::class];
        yield 'a URL' => [Bridge\Node\UrlNode::for($url)->value, ['url' => $url, 'base' => 'https://example.com'], Bridge\Node\UrlNode::class, Bridge\Props\UrlNodeProps::class];
        yield 'a verbatim link' => [Bridge\Node\VerbatimLinkNode::for('/about')->value, ['link' => '/about'], Bridge\Node\VerbatimLinkNode::class, Bridge\Props\VerbatimLinkNodeProps::class];
        yield 'the front page' => [Bridge\Node\FrontNode::ID, ['path' => '/node/1'], Bridge\Node\FrontNode::class, Bridge\Props\FrontNodeProps::class];
        yield 'a local file' => ['file:local:private:0123abcd', ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'private', 'path' => 'a.txt', 'uri' => 'private://a.txt'], Source\FileSystem\LocalFileNode::class, Source\FileSystem\FileNodeProps::class];
        yield 'a Flysystem file' => ['file:flysystem:s3:0123abcd', ['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM, 'scheme' => 's3', 'path' => 'a.txt', 'uri' => 's3://a.txt'], Source\FileSystem\FlysystemFileNode::class, Source\FileSystem\FileNodeProps::class];
        yield 'an S3 file' => ['file:s3:s3:0123abcd', ['fileSystem' => Source\FileSystem\S3FileNode::FILE_SYSTEM, 'scheme' => 's3', 'path' => 'a.txt', 'uri' => 's3://a.txt'], Source\FileSystem\S3FileNode::class, Source\FileSystem\FileNodeProps::class];
        yield 'an entity named by uuid that no entity has' => ['drupal:missing-entity:media:0b9e4a51-8c2d-4f0e-9a7b-3c5d6e7f8a90', (new Bridge\Node\MissingEntityNode('media', '0b9e4a51-8c2d-4f0e-9a7b-3c5d6e7f8a90'))->props()->toArray(), Bridge\Node\MissingEntityNode::class, Bridge\Props\DrupalNodeProps::class];
        yield 'a remote resource' => [$remote->id()->value, $remote->props()->toArray(), Source\Remote\RemoteNode::class, Bridge\Props\DrupalNodeProps::class];
        yield 'any other node' => ['LON', ['name' => 'London'], Node\Node::class, Bridge\Props\DrupalNodeProps::class];
    }

    /**
     * @param array<string, mixed> $props
     * @param class-string<Node\NodeInterface> $nodeClass
     * @param class-string<Props\NodePropsInterface> $propsClass
     */
    #[DataProvider('nodes')]
    public function testPropsClass(string $id, array $props, string $nodeClass, string $propsClass): void
    {
        $node = (new Bridge\Node\DrupalNodeFactory())->create(Id\NodeId::of($id), Props\NodeProps::of($props));
        self::assertSame($nodeClass, $node->node::class, 'The node factory builds the node');

        $typed = (new Bridge\Props\DrupalPropsFactory())->createNodeProps($node->node, $node->props);
        self::assertSame($propsClass, $typed::class);
        self::assertTrue($typed->equals($node->props), 'Typed, the props are the same props');
    }

    /**
     * Every node class the node factory builds is covered.
     */
    public function testEveryNodeClass(): void
    {
        $built = [...(new \ReflectionClassConstant(Bridge\Node\DrupalNodeFactory::class, 'CLASSES'))->getValue(), Node\Node::class];
        $covered = array_map(static fn (array $case): string => $case[2], iterator_to_array(self::nodes()));

        self::assertEqualsCanonicalizing($built, array_values($covered), 'A node class of DrupalNodeFactory with no case in nodes()');
    }

    /**
     * Every edge is a reference edge.
     */
    public function testEdgeProps(): void
    {
        $props = (new Bridge\Props\DrupalPropsFactory())->createEdgeProps(Edge\Edge::of(new Node\Node(Id\NodeId::of('a')), new Node\Node(Id\NodeId::of('b'))), Props\EdgeProps::of(['field' => 'field_a,field_b']));

        self::assertSame(Bridge\Source\Edge\ReferenceEdgeProps::class, $props::class);
        self::assertSame(['field_a', 'field_b'], $props->fields);
    }

    /**
     * An added class is asked first.
     */
    public function testAddedClassFirst(): void
    {
        $factory = new Bridge\Props\DrupalPropsFactory();
        $factory->addNodePropsClass(Bridge\Node\UrlNode::class, Bridge\Props\EntityNodeProps::class);
        $factory->addNodePropsClass(Bridge\Node\DrupalEntityNode::class, Bridge\Props\DrupalNodeProps::class);
        $node = Bridge\Node\DrupalEntityNode::fromStored(Id\NodeId::of('drupal:entity:node:12'), Props\NodeProps::of());

        self::assertSame(Bridge\Props\DrupalNodeProps::class, $factory->createNodeProps($node, Props\NodeProps::of())::class, 'An added class replaces this package\'s');
    }

    /**
     * An added class is a props class of a node class.
     */
    public function testAddedClassNotProps(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Bridge\Props\DrupalPropsFactory())->addNodePropsClass(Node\Node::class, Node\Node::class);
    }
}

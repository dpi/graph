<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Bridge\Drupal\Node\DrupalNodeFactory;
use Dpi\Graph\Edge;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;

/**
 * The props factory of the graph of a Drupal site.
 *
 * Similar to DrupalNodeFactory for nodes.
 *
 * Each node class that DrupalNodeFactory builds has a separate props class. For
 * example, EntityNodeProps for a content entity node, MenuLinkNodeProps for a
 * menu link node, and FileNodeProps for a file node. Any other node uses
 * DrupalNodeProps, and an edge uses ReferenceEdgeProps. The store then reads
 * back the properties as the `drupal` source wrote the node or edge.
 *
 * A module adds props classes for the module node classes with
 * addNodePropsClass(). Add the classes with a method call on the service,
 * `calls: [[addNodePropsClass, ['Drupal\my_module\MyNode',
 * 'Drupal\my_module\MyNodeProps']]]`, or with a compiler pass that adds the
 * call. The added classes are asked before the classes of this package.
 */
final class DrupalPropsFactory implements Props\PropsFactoryInterface
{
    /**
     * The props classes, ordered. The first class that applies() builds the props.
     *
     * @var array<class-string<Node\NodeInterface>, class-string<Props\NodePropsInterface>>
     */
    private const NODE_PROPS = [
        Bridge\Node\DrupalEntityNode::class => EntityNodeProps::class,
        Bridge\Node\DrupalConfigEntityNode::class => ConfigEntityNodeProps::class,
        Bridge\Node\LayoutSectionNode::class => LayoutSectionNodeProps::class,
        Bridge\Node\MenuLinkNode::class => MenuLinkNodeProps::class,
        Bridge\Node\ThemeRegionNode::class => ThemeRegionNodeProps::class,
        Bridge\Node\PluginDefinitionNode::class => PluginDefinitionNodeProps::class,
        Bridge\Node\DisplayModeNode::class => DisplayModeNodeProps::class,
        Bridge\Node\UrlNode::class => UrlNodeProps::class,
        Bridge\Node\VerbatimLinkNode::class => VerbatimLinkNodeProps::class,
        Bridge\Node\FrontNode::class => FrontNodeProps::class,
        Source\FileSystem\FileNodeInterface::class => Source\FileSystem\FileNodeProps::class,
    ];

    /**
     * The props classes that other modules added (addNodePropsClass()), by node
     * class, asked first, in the order added.
     *
     * @var array<class-string<Node\NodeInterface>, class-string<Props\NodePropsInterface>>
     */
    private array $nodePropsClasses = [];

    /**
     * Adds the props class of a node class, asked before the classes of this
     * package.
     *
     * The node class may be a class or an interface that the nodes are
     * instances of.
     *
     * @param class-string<Node\NodeInterface> $nodeClass
     * @param class-string<Props\NodePropsInterface> $propsClass
     *
     * @throws \InvalidArgumentException
     *   when the node class is not a NodeInterface, or the props class is not a
     *   NodePropsInterface
     */
    public function addNodePropsClass(string $nodeClass, string $propsClass): void
    {
        if (!is_subclass_of($nodeClass, Node\NodeInterface::class)) {
            throw new \InvalidArgumentException(sprintf('A node class is a %s, got %s', Node\NodeInterface::class, $nodeClass));
        }
        if (!is_subclass_of($propsClass, Props\NodePropsInterface::class)) {
            throw new \InvalidArgumentException(sprintf('A node props class is a %s, got %s', Props\NodePropsInterface::class, $propsClass));
        }
        $this->nodePropsClasses[$nodeClass] ??= $propsClass;
    }

    public function createNodeProps(Node\NodeInterface $node, Props\NodePropsInterface $props): Props\NodePropsInterface
    {
        // asked in turn, not merged. An added class for a node class of this
        // package replaces the props class of this package.
        foreach ([$this->nodePropsClasses, self::NODE_PROPS] as $classes) {
            foreach ($classes as $nodeClass => $propsClass) {
                if ($node instanceof $nodeClass) {
                    return $propsClass::of($props);
                }
            }
        }

        return DrupalNodeProps::of($props);
    }

    public function createEdgeProps(Edge\Edge $edge, Props\EdgePropsInterface $props): Props\EdgePropsInterface
    {
        return Bridge\Source\Edge\ReferenceEdgeProps::of($props);
    }
}

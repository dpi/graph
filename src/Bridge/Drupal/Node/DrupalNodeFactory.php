<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Node;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;

/**
 * The node factory of the graph of a Drupal site.
 */
final class DrupalNodeFactory implements Node\NodeFactoryInterface
{
    /**
     * The node classes, ordered. The first class that applies() builds the node.
     *
     * @var list<class-string<Node\NodeInterface>>
     */
    private const CLASSES = [
        DrupalEntityNode::class,
        MissingEntityNode::class,
        DrupalConfigEntityNode::class,
        LayoutSectionNode::class,
        MenuLinkNode::class,
        ThemeRegionNode::class,
        PluginDefinitionNode::class,
        DisplayModeNode::class,
        UrlNode::class,
        VerbatimLinkNode::class,
        FrontNode::class,
        Source\FileSystem\LocalFileNode::class,
        Source\FileSystem\FlysystemFileNode::class,
        Source\FileSystem\S3FileNode::class,
        Source\Remote\RemoteNode::class,
    ];

    /**
     * The classes that other modules added (addNodeClass()), asked first, in
     * the order added.
     *
     * @var list<class-string<Node\NodeInterface>>
     */
    private array $nodeClasses = [];

    /**
     * Adds a node class for the factory to build, asked before the classes of
     * this package.
     *
     * The first class whose applies() is true builds the node.
     *
     * @param class-string<Node\NodeInterface> $class
     *
     * @throws \InvalidArgumentException
     *   when the class is not a NodeInterface
     */
    public function addNodeClass(string $class): void
    {
        if (!is_subclass_of($class, Node\NodeInterface::class)) {
            throw new \InvalidArgumentException(sprintf('A node class is a %s, got %s', Node\NodeInterface::class, $class));
        }
        if (!in_array($class, $this->nodeClasses, true)) {
            $this->nodeClasses[] = $class;
        }
    }

    public function create(Id\NodeId $id, Props\NodePropsInterface $props): Node\NodeWithProps
    {
        $class = Node\Node::class;
        foreach ([...$this->nodeClasses, ...self::CLASSES] as $candidate) {
            if ($candidate::applies($id, $props)) {
                $class = $candidate;
                break;
            }
        }

        return new Node\NodeWithProps($class::fromStored($id, $props), $props);
    }
}

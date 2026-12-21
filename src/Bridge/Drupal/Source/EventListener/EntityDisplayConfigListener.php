<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The `entity-display-config` feature: links displays to the config they use.
 *
 * The feature adds the view and form modes of an entity type (DisplayModeNode,
 * DisplayModes) and the view and form displays, per entity type as the type is
 * loaded. Each display has an edge to the display bundle, to the display mode,
 * and to the formatter or widget definition of each field that the display
 * shows (PluginDefinitionNode).
 */
#[AsEntityGraphListener(
    description: 'Links each form and view display to its bundle, to its form or view mode, and to the widget or formatter plugin of each field it shows.',
    enabledByDefault: false,
)]
final class EntityDisplayConfigListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'entity-display-config';

    /**
     * @var array<string, PluginManagerInterface>
     *   keyed by plugin type
     */
    private readonly array $plugins;

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\DisplayModes $modes,
        #[Autowire(service: 'plugin.manager.field.formatter')]
        PluginManagerInterface $formatters,
        #[Autowire(service: 'plugin.manager.field.widget')]
        PluginManagerInterface $widgets,
    ) {
        $this->plugins = [
            Bridge\Entity\DisplayContext::View->pluginType() => $formatters,
            Bridge\Entity\DisplayContext::Form->pluginType() => $widgets,
        ];
    }

    #[AsEventListener]
    public function addDisplays(Bridge\Source\Event\EntityTypeLoadingEvent $event): void
    {
        $load = $event->load;
        $entityTypeId = $event->entityTypeId;
        $bundleEntityTypeId = $this->entityTypeManager->getDefinition($entityTypeId)->getBundleEntityType();

        foreach (Bridge\Entity\DisplayContext::cases() as $context) {
            foreach ($this->modes->modes($context, $entityTypeId) as $mode => $label) {
                $modeNode = Bridge\Node\DisplayModeNode::of($context, $entityTypeId, $mode, $label);
                $event->addNode($modeNode, $modeNode->props());
            }

            $pluginType = $context->pluginType();
            foreach ($this->entityTypeManager->getStorage($context->displayEntityTypeId())->loadByProperties(['targetEntityType' => $entityTypeId]) as $display) {
                if (!$display instanceof EntityDisplayInterface) {
                    continue;
                }
                $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($display);
                $id = $node->id();
                $event->addNode($node, $node->props());
                // A disabled display is in no revision state.
                $in = $display->status() ? Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current) : Bridge\Revision\RevisionStates::none();
                $relation = Bridge\Entity\DisplayContext::View === $context ? Bridge\Source\Edge\Relation::FORMATTER : Bridge\Source\Edge\Relation::WIDGET;

                if (null !== $bundleEntityTypeId) {
                    $load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                        from: $id,
                        // Bundle config node:
                        to: Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of($bundleEntityTypeId, $display->getTargetBundle())),
                        relation: Bridge\Source\Edge\Relation::BUNDLE,
                        field: null,
                        langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
                        in: $in,
                    ));
                }
                // to a mode in the registry, or to no mode
                $load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                    from: $id,
                    // Display mode node.
                    to: Bridge\Node\DisplayModeNode::for($context, $entityTypeId, $display->getMode()),
                    relation: Bridge\Source\Edge\Relation::DISPLAY_MODE,
                    field: null,
                    langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
                    in: $in,
                ));

                foreach ($display->getComponents() as $name => $component) {
                    $pluginId = $component['type'] ?? null;
                    if (!\is_string($pluginId) || '' === $pluginId) {
                        // not a field component (an extra field, such as the
                        // links of a node), or a component with no plugin
                        continue;
                    }
                    $definition = $this->plugins[$pluginType]->getDefinition($pluginId, false);
                    $plugin = Bridge\Node\PluginDefinitionNode::of($pluginType, $pluginId, \is_array($definition) ? $definition : null);
                    $event->addNode($plugin, $plugin->props(), $id);
                    $load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                        from: $id,
                        to: $plugin->id(),
                        relation: $relation,
                        field: null,
                        langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
                        in: $in,
                        props: ['component' => (string) $name],
                    ));
                }
            }
        }
    }
}

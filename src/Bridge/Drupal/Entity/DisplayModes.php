<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Entity;

use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * The display modes of an entity type, from the Drupal registry of modes.
 *
 * Labels for displays are made here too, since a display has no label.
 */
final class DisplayModes
{
    public function __construct(
        private readonly EntityDisplayRepositoryInterface $displayRepository,
        private readonly EntityTypeBundleInfoInterface $bundleInfo,
        private readonly EntityTypeManagerInterface $entityTypeManager,
    ) {
    }

    /**
     * @return array<string, string>
     *   mode => the mode label
     */
    public function modes(DisplayContext $context, string $entityTypeId): array
    {
        $options = match ($context) {
            DisplayContext::View => $this->displayRepository->getViewModeOptions($entityTypeId),
            DisplayContext::Form => $this->displayRepository->getFormModeOptions($entityTypeId),
        };
        $modes = [];
        foreach ($options as $mode => $label) {
            $modes[(string) $mode] = (string) $label;
        }

        return $modes;
    }

    /**
     * Makes a label for a display.
     *
     * A display has no label, and a Layout Builder display has only the bundle
     * label. The label is made of the display bundle, the entity type when the
     * bundle is not the entity type itself, the mode and the context. For
     * example: "Article (Content): Teaser view display".
     */
    public function label(EntityDisplayInterface $display): string
    {
        $entityTypeId = $display->getTargetEntityTypeId();
        $bundle = $display->getTargetBundle();
        $context = DisplayContext::of($display);
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId, false);
        $entityTypeLabel = null === $entityType ? $entityTypeId : (string) $entityType->getLabel();
        $bundleLabel = $this->bundleInfo->getBundleInfo($entityTypeId)[$bundle]['label'] ?? $bundle;
        $owner = $bundle === $entityTypeId ? $entityTypeLabel : \sprintf('%s (%s)', (string) $bundleLabel, $entityTypeLabel);
        $mode = $this->modes($context, $entityTypeId)[$display->getMode()] ?? $display->getMode();

        return \sprintf('%s: %s %s display', $owner, $mode, $context->value);
    }
}

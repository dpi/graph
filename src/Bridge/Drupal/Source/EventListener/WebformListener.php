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
use Dpi\Graph\Id;
use Drupal\webform\Plugin\WebformElement\WebformCompositeBase;
use Drupal\webform\Plugin\WebformElement\WebformManagedFileBase;
use Drupal\webform\Plugin\WebformElementManagerInterface;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links webforms to submissions, and submissions to the uploaded files.
 *
 * Webform stores submission values outside fields, so ReferenceFieldListener
 * finds no reference to the uploads. The webform node has an edge to each
 * submission (Relation::WEBFORM_SUBMISSION), and each submission an edge to
 * each uploaded file (Relation::REFERENCE, with the element key as `field`).
 */
#[AsEntityGraphListener(
    description: 'Links each webform to the webform submissions, and each submission to the files uploaded with the submission.',
    modules: ['webform'],
)]
final class WebformListener
{
    /**
     * The feature id that a site uses to enable or disable the listener
     * (EntityGraphListenersPass).
     */
    public const ID = 'webform';

    /**
     * The base field of a webform submission that names the webform.
     */
    public const WEBFORM_FIELD = 'webform_id';

    public function __construct(
        #[Autowire(service: 'plugin.manager.webform.element')]
        private readonly ?WebformElementManagerInterface $elements = null,
    ) {
    }

    #[AsEventListener(priority: 300)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $submission = $event->entity;
        if (!$submission instanceof WebformSubmissionInterface) {
            return;
        }
        $webform = $submission->getWebform();
        if (!$webform instanceof WebformInterface) {
            return;
        }

        $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($webform);
        $event->addNode($node, $node->props());
        $event->addEdgeBetween(
            from: $node->id(),
            to: $event->from,
            relation: Bridge\Source\Edge\Relation::WEBFORM_SUBMISSION,
            field: self::WEBFORM_FIELD,
            langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
        );

        foreach ($this->files($webform, $submission) as $key => $to) {
            $event->addEdge(
                to: $to,
                relation: Bridge\Source\Edge\Relation::REFERENCE,
                field: $key,
                langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
            );
        }
    }

    /**
     * Gets the file entity nodes of the managed file elements of a submission.
     *
     * @return \Generator<string, Id\NodeId>
     *   element key => file entity node id. A key repeats for each file.
     */
    private function files(WebformInterface $webform, WebformSubmissionInterface $submission): \Generator
    {
        if (null === $this->elements) {
            return;
        }
        $data = $submission->getData();
        foreach ($webform->getElementsManagedFiles() as $key) {
            $key = (string) $key;
            $element = $webform->getElement($key);
            if (!\is_array($element) || !\array_key_exists($key, $data)) {
                continue;
            }
            $plugin = $this->elements->getElementInstance($element);
            if ($plugin instanceof WebformCompositeBase) {
                $items = $plugin->hasMultipleValues($element) ? $data[$key] : [$data[$key]];
                foreach (\is_array($items) ? $items : [] as $item) {
                    foreach ($plugin->getManagedFiles($element) as $compositeKey) {
                        yield from self::fileNodes($key, \is_array($item) ? $item[$compositeKey] ?? null : null);
                    }
                }
            } elseif ($plugin instanceof WebformManagedFileBase) {
                yield from self::fileNodes($key, $data[$key]);
            }
        }
    }

    /**
     * Gets the file entity nodes of an element value, one file id or a list.
     *
     * @return \Generator<string, Id\NodeId>
     *   element key => file entity node id
     */
    private static function fileNodes(string $key, mixed $value): \Generator
    {
        foreach (\is_array($value) ? $value : [$value] as $fileId) {
            if (\is_int($fileId) || (\is_string($fileId) && \ctype_digit($fileId))) {
                yield $key => Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', $fileId));
            }
        }
    }
}

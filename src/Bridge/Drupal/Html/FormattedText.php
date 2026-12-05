<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Html;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\filter\Plugin\FilterInterface;

/**
 * Filters the HTML of a formatted text field through the text format.
 *
 * The text of each item goes through the filters of the item format (the core
 * `processed_text`), in the entity language. The URLs are the URLs a visitor
 * gets.
 *
 * The output skips a link that the format strips, such as a tag the format does
 * not allow, or an image from another site with "Restrict images to this site".
 * The output contains a link that a filter makes, such as a URL in plain text
 * with "Convert URLs into links". An item of a format that does not exist is
 * filtered with the Drupal fallback format.
 *
 * The filters that transform reversibly are skipped: embeds (`<drupal-media>`,
 * `<drupal-entity>`), which render entities, captions and alignment. An
 * embedded entity is a separate edge (MediaEmbedListener, EntityEmbedListener),
 * read from the text as written. The URLs in the rendered entity belong to the
 * entity, not the text.
 *
 * The output is kept for the most recent texts filtered, removing the oldest
 * first. Each URL collector filters the same text in turn.
 */
final class FormattedText
{
    /**
     * The number of texts whose output is kept.
     */
    private const KEPT = 200;

    /**
     * @var array<string, string>
     *   the output, keyed by a hash of the format, language and text
     */
    private array $kept = [];

    /**
     * @var \SplQueue<string>
     *   the keys of the output kept, oldest first
     */
    private readonly \SplQueue $order;

    public function __construct(
        private readonly RendererInterface $renderer,
    ) {
        $this->order = new \SplQueue();
    }

    /**
     * Gets the output of a field of an entity, for each item and property
     * (`value`, `summary`).
     *
     * @return \Generator<string>
     */
    public function of(Bridge\Field\TextField $field, ContentEntityInterface $entity): \Generator
    {
        $langcode = $entity->language()->getId();
        foreach ($entity->get($field->name) as $item) {
            $format = $item->get('format')->getValue();
            foreach ($field->properties as $property) {
                $text = $item->get($property)->getValue();
                if (is_string($text) && '' !== $text) {
                    yield $this->filter($text, is_string($format) ? $format : null, $langcode);
                }
            }
        }
    }

    private function filter(string $text, ?string $format, string $langcode): string
    {
        $key = hash('xxh128', $format . "\0" . $langcode . "\0" . $text);

        return $this->kept[$key] ??= (function () use ($key, $text, $format, $langcode): string {
            if (count($this->order) >= self::KEPT) {
                unset($this->kept[$this->order->dequeue()]);
            }
            $this->order->enqueue($key);

            $element = [
                '#type' => 'processed_text',
                '#text' => $text,
                '#format' => $format,
                '#langcode' => $langcode,
                '#filter_types_to_skip' => [FilterInterface::TYPE_TRANSFORM_REVERSIBLE],
            ];

            return (string) $this->renderer->renderInIsolation($element);
        })();
    }
}

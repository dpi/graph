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
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\filter\FilterFormatInterface;
use Drupal\filter\FilterPluginCollection;
use Drupal\filter\Plugin\FilterBase;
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
 *
 * The filters of the format run directly, in the order and with the rules of
 * the core `processed_text`. The filters that never change a URL
 * (LINK_NEUTRAL) are skipped. A format that does not exist or is disabled goes
 * through the renderer.
 *
 * With a cache backend, the output is also cached by a hash of the format,
 * language and text, with the cache tags of the format and the filters. A text
 * that has not changed is not filtered again by the next load. The renderer
 * output is not cached.
 */
final class FormattedText
{
    /**
     * The number of texts whose output is kept.
     */
    private const KEPT = 200;

    /**
     * The filters that are skipped: each only reformats the markup.
     *
     * A filter listed here never adds, removes or changes a URL. Each filter
     * costs a full parse and serialize of the text.
     *
     * @var list<string>
     */
    private const LINK_NEUTRAL = [
        'filter_htmlcorrector',
    ];

    /**
     * The version of the filtered output in the cache.
     *
     * Increase the version when the filtering changes, so the output cached
     * before the change is not used.
     */
    private const CACHE_VERSION = '1';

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
        private readonly ?EntityTypeManagerInterface $entityTypeManager = null,
        private readonly ?CacheBackendInterface $cache = null,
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

            $cid = self::CACHE_VERSION . ':' . $key;
            $cached = $this->cache?->get($cid);
            if (is_object($cached) && is_string($cached->data)) {
                return $cached->data;
            }

            $processed = $this->process($text, $format, $langcode);
            if (null === $processed) {
                $element = [
                    '#type' => 'processed_text',
                    '#text' => $text,
                    '#format' => $format,
                    '#langcode' => $langcode,
                    '#filter_types_to_skip' => [FilterInterface::TYPE_TRANSFORM_REVERSIBLE],
                ];

                return (string) $this->renderer->renderInIsolation($element);
            }
            [$output, $cacheability] = $processed;
            if (Cache::PERMANENT === $cacheability->getCacheMaxAge()) {
                $this->cache?->set($cid, $output, Cache::PERMANENT, $cacheability->getCacheTags());
            }

            return $output;
        })();
    }

    /**
     * Runs the filters of an enabled format on a text.
     *
     * The filters run as in ProcessedText::preRenderText(), without the
     * reversible transformations and the link-neutral filters (LINK_NEUTRAL).
     * HTML restrictors always run.
     *
     * @return array{0: string, 1: CacheableMetadata}|null
     *   the output and its cacheability, or null when the format does not
     *   exist or is disabled
     */
    private function process(string $text, ?string $formatId, string $langcode): ?array
    {
        if (null === $formatId || null === $this->entityTypeManager) {
            return null;
        }
        $format = $this->entityTypeManager->getStorage('filter_format')->load($formatId);
        if (!$format instanceof FilterFormatInterface || !$format->status()) {
            return null;
        }
        $collection = $format->filters();
        \assert($collection instanceof FilterPluginCollection);
        $filters = [];
        foreach ($collection as $filter) {
            // ProcessedText::preRenderText() also reads the status property of
            // FilterBase.
            \assert($filter instanceof FilterBase);
            $type = $filter->getType();
            $applies = FilterInterface::TYPE_HTML_RESTRICTOR === $type
                || (FilterInterface::TYPE_TRANSFORM_REVERSIBLE !== $type && !in_array($filter->getPluginId(), self::LINK_NEUTRAL, true));
            if (true === $filter->status && $applies) {
                $filters[] = $filter;
            }
        }
        $cacheability = CacheableMetadata::createFromObject($format);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        foreach ($filters as $filter) {
            $text = $filter->prepare($text, $langcode);
        }
        foreach ($filters as $filter) {
            $result = $filter->process($text, $langcode);
            $cacheability = $cacheability->merge(CacheableMetadata::createFromObject($result));
            $text = $result->getProcessedText();
        }

        return [$text, $cacheability];
    }
}

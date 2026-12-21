<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use function Safe\preg_split;

/**
 * Stores the layout of the Graph tab: sections of one or two columns of blocks.
 */
final readonly class GraphTabLayout {

  /**
   * The most columns a section has.
   */
  public const int MAX_COLUMNS = 2;

  /**
   * @param list<list<list<\Drupal\graph\Settings\GraphTabBlock>>> $sections
   *   The sections, each a list of columns of blocks.
   */
  private function __construct(
    public array $sections,
  ) {
  }

  /**
   * Creates a layout from sections.
   *
   * @param list<list<list<\Drupal\graph\Settings\GraphTabBlock>>> $sections
   *   The sections, each a list of columns of blocks.
   *
   * @throws \InvalidArgumentException
   *   When the layout is not valid.
   */
  public static function create(array $sections): self {
    $seen = [];
    $kept = [];
    foreach ($sections as $columns) {
      if ($columns === [] || \count($columns) > self::MAX_COLUMNS) {
        throw new \InvalidArgumentException(\sprintf('A section has one or %d columns, not %d.', self::MAX_COLUMNS, \count($columns)));
      }
      foreach ($columns as $blocks) {
        foreach ($blocks as $block) {
          if (isset($seen[$block->value])) {
            throw new \InvalidArgumentException(\sprintf('The block %s is in the layout twice.', $block->value));
          }
          $seen[$block->value] = TRUE;
        }
      }
      if (\array_any($columns, static fn (array $blocks): bool => $blocks !== [])) {
        $kept[] = $columns;
      }
    }

    return new self(sections: $kept);
  }

  /**
   * Gets the layout used when a preset has none.
   */
  public static function defaults(): self {
    return new self(sections: [
      [[GraphTabBlock::Map]],
      [[GraphTabBlock::UsedBy, GraphTabBlock::Uses]],
      [[GraphTabBlock::NodeProperties]],
      [[GraphTabBlock::EdgePropertiesOut], [GraphTabBlock::EdgePropertiesIn]],
    ]);
  }

  /**
   * Gets the layout stored in config, or the defaults when there is none.
   *
   * What is not valid is skipped.
   */
  public static function fromConfig(mixed $config): self {
    if (!\is_array($config)) {
      return self::defaults();
    }

    $seen = [];
    $sections = [];
    foreach ($config as $section) {
      $columns = [];
      $values = \is_array($section) && \is_array($section['columns'] ?? NULL) ? $section['columns'] : [];
      foreach (\array_slice(\array_values($values), 0, self::MAX_COLUMNS) as $values) {
        $blocks = [];
        foreach (\is_array($values) ? $values : [] as $value) {
          $block = GraphTabBlock::tryFrom(\is_string($value) ? $value : '');
          if ($block !== NULL && !isset($seen[$block->value])) {
            $seen[$block->value] = TRUE;
            $blocks[] = $block;
          }
        }
        $columns[] = $blocks;
      }
      if ($columns !== []) {
        $sections[] = $columns;
      }
    }

    return self::create($sections);
  }

  /**
   * Checks whether a block is in a column of the layout.
   */
  public function has(GraphTabBlock $block): bool {
    return \array_any($this->sections, static fn (array $columns): bool => \array_any($columns, static fn (array $blocks): bool => \in_array($block, $blocks, TRUE)));
  }

  /**
   * Converts the layout to config.
   *
   * @return list<array{columns: list<list<string>>}>
   *   The layout as config.
   */
  public function toConfig(): array {
    return \array_map(static fn (array $columns): array => [
      'columns' => \array_map(static fn (array $blocks): array => \array_map(static fn (GraphTabBlock $block): string => $block->value, $blocks), $columns),
    ], $this->sections);
  }

  /**
   * Gets a layout from text.
   *
   * For example:
   *
   * @code
   * map
   * used-by | uses
   * node-properties
   * edge-properties-out | edge-properties-in
   * @endcode
   *
   * @throws \InvalidArgumentException
   *   When the text is not a layout.
   */
  public static function fromText(string $text): self {
    $sections = [];
    foreach (preg_split('/\R/', $text) as $line) {
      if (\trim($line) === '') {
        continue;
      }
      $columns = [];
      foreach (\explode('|', $line) as $column) {
        $blocks = [];
        foreach (\explode(',', $column) as $value) {
          $value = \trim($value);
          if ($value === '') {
            continue;
          }
          $blocks[] = GraphTabBlock::tryFrom($value) ?? throw new \InvalidArgumentException(\sprintf('%s is not a block. The blocks are %s.', $value, \implode(', ', \array_column(GraphTabBlock::cases(), 'value'))));
        }
        $columns[] = $blocks;
      }
      $sections[] = $columns;
    }

    return self::create($sections);
  }

  /**
   * Formats the layout as text (fromText()).
   */
  public function toText(): string {
    $lines = [];
    foreach ($this->sections as $columns) {
      $texts = \array_map(static fn (array $blocks): string => \implode(', ', \array_map(static fn (GraphTabBlock $block): string => $block->value, $blocks)), $columns);
      $lines[] = \trim(\implode(' | ', $texts));
    }

    return \implode("\n", $lines);
  }

}

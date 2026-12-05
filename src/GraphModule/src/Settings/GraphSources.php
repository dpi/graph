<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Source;

/**
 * Lists the sources a graph (Graph) can have.
 *
 * Every source in the source locator (GraphServiceRegistrar::SOURCES) is listed by name, with the label and description
 * from the #[AsGraphSource] attribute. Modules and the site register the sources. The module sources (own()) come
 * first, in the order of OWN. The remaining sources follow, sorted by name.
 *
 * The locator knows a source by name only, so each source is built to read the attribute. A source that cannot be built
 * is skipped.
 */
final class GraphSources {

  /**
   * The module sources, in order: files on disk, content entities, menus and the block layout.
   *
   * @var list<class-string<\Dpi\Graph\Source\GraphSourceInterface>>
   */
  public const OWN = [Bridge\Source\DrupalFileSystemSource::class, Bridge\Source\EntityGraphSource::class, Bridge\Source\MenuGraphSource::class, Bridge\Source\BlockGraphSource::class];

  /**
   * The sources, keyed by name, once listed.
   *
   * @var array<string, \Dpi\Graph\Source\AsGraphSource>|null
   */
  private ?array $sources = NULL;

  /**
   * @param \Dpi\Graph\DependencyInjection\GraphSourceLocator $locator
   *   The source locator, GraphServiceRegistrar::SOURCES.
   */
  public function __construct(
    private readonly DependencyInjection\GraphSourceLocator $locator,
  ) {
  }

  /**
   * @return array<string, \Dpi\Graph\Source\AsGraphSource>
   *   The attribute of each source, keyed by source name.
   */
  public function all(): array {
    if ($this->sources !== NULL) {
      return $this->sources;
    }

    $sources = [];
    foreach ($this->locator->names() as $name) {
      try {
        $sources[$name] = Source\AsGraphSource::of($this->locator->get($name));
      }
      catch (\Throwable) {
        continue;
      }
    }
    $own = \array_flip($this->own());
    \uksort($sources, static fn (string $a, string $b): int => [$own[$a] ?? \PHP_INT_MAX, $a] <=> [$own[$b] ?? \PHP_INT_MAX, $b]);

    return $this->sources = $sources;
  }

  /**
   * @return list<string>
   *   The names of the module sources (OWN), in order.
   */
  public function own(): array {
    return \array_map(Source\AsGraphSource::nameOf(...), self::OWN);
  }

  /**
   * Gets the label of a source.
   *
   * The name is returned when the source is not in all().
   */
  public function label(string $name): string {
    return ($this->all()[$name] ?? NULL)?->label() ?? $name;
  }

}

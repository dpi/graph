<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\graph\Entity\Graph;

/**
 * The settings of each source, for every graph and for one graph.
 *
 * The default settings of a source apply to every graph, and are stored in graph.settings (`source-settings`). A graph
 * can have settings for a source, stored in the config of the graph (`source-settings`). The settings of the graph
 * then replace the default settings of the source. The two are not merged.
 *
 * The settings are stored as arrays, by source name. SourceSettingsSerializer converts the arrays to and from the
 * settings objects.
 *
 * A source that has settings implements ConfigurableSourceInterface, and names the class of the settings. For example,
 * the settings of MenuGraphSource are MenuSettings.
 */
final readonly class GraphSourceSettings {

  /**
   * The key of the source settings, in graph.settings and in the config of a graph.
   */
  private const KEY = 'source-settings';

  public function __construct(
    private ConfigFactoryInterface $configFactory,
    private Bridge\Source\SourceSettingsSerializer $serializer,
  ) {
  }

  /**
   * Gets the default settings of a source.
   *
   * The settings are an object of the settings class of the source. For example, the settings of MenuGraphSource are
   * MenuSettings. The settings are those that the settings class makes without arguments, until the default settings
   * are saved.
   *
   * @template TSettings of \Dpi\Graph\Bridge\Drupal\Source\SourceSettingsInterface
   *
   * @phpstan-param class-string<\Dpi\Graph\Bridge\Drupal\Source\ConfigurableSourceInterface<TSettings>> $source
   *
   * @phpstan-return TSettings
   */
  public function default(string $source): Bridge\Source\SourceSettingsInterface {
    $settings = self::stored($this->configFactory->get('graph.settings')->get(self::KEY), $source);

    return $this->serializer->denormalize($source, $settings ?? []);
  }

  /**
   * Saves the default settings of a source.
   *
   * The source is the class of the source, such as MenuGraphSource.
   *
   * @template TSettings of \Dpi\Graph\Bridge\Drupal\Source\SourceSettingsInterface
   *
   * @phpstan-param class-string<\Dpi\Graph\Bridge\Drupal\Source\ConfigurableSourceInterface<TSettings>> $source
   * @phpstan-param TSettings $settings
   */
  public function setDefault(string $source, Bridge\Source\SourceSettingsInterface $settings): void {
    $config = $this->configFactory->getEditable('graph.settings');
    $config->set(self::KEY, $this->with($config->get(self::KEY), $source, $settings))->save();
  }

  /**
   * Gets the settings of a source that replace the default settings of the source for a graph.
   *
   * @template TSettings of \Dpi\Graph\Bridge\Drupal\Source\SourceSettingsInterface
   *
   * @phpstan-param class-string<\Dpi\Graph\Bridge\Drupal\Source\ConfigurableSourceInterface<TSettings>> $source
   *
   * @return TSettings|null
   *   NULL when the graph uses the default settings of the source.
   */
  public function of(Graph $graph, string $source): ?Bridge\Source\SourceSettingsInterface {
    $settings = self::stored($graph->get(self::KEY), $source);

    return $settings === NULL ? NULL : $this->serializer->denormalize($source, $settings);
  }

  /**
   * Sets the settings of a source that replace the default settings of the source for a graph.
   *
   * The source is the class of the source, such as MenuGraphSource. NULL settings make the graph use the default
   * settings of the source. The graph is not saved.
   *
   * @template TSettings of \Dpi\Graph\Bridge\Drupal\Source\SourceSettingsInterface
   *
   * @phpstan-param class-string<\Dpi\Graph\Bridge\Drupal\Source\ConfigurableSourceInterface<TSettings>> $source
   * @phpstan-param TSettings|null $settings
   */
  public function set(Graph $graph, string $source, ?Bridge\Source\SourceSettingsInterface $settings): Graph {
    $graph->set(
        property_name: self::KEY,
        value: $this->with($graph->get(self::KEY), $source, $settings),
    );

    return $graph;
  }

  /**
   * Gets the stored settings of a source from the stored settings of every source.
   *
   * @phpstan-param class-string<\Dpi\Graph\Source\GraphSourceInterface> $source
   * @phpstan-return array<mixed>|null
   */
  private static function stored(mixed $all, string $source): ?array {
    $settings = \is_array($all) ? $all[Source\AsGraphSource::nameOf($source)] ?? NULL : NULL;

    return \is_array($settings) ? $settings : NULL;
  }

  /**
   * Makes the stored settings of every source with the settings of one source replaced, or removed for NULL.
   *
   * @phpstan-param class-string<\Dpi\Graph\Source\GraphSourceInterface> $source
   * @phpstan-return array<mixed>
   */
  private function with(mixed $all, string $source, ?Bridge\Source\SourceSettingsInterface $settings): array {
    $all = \is_array($all) ? $all : [];
    unset($all[Source\AsGraphSource::nameOf($source)]);
    if ($settings !== NULL) {
      $all[Source\AsGraphSource::nameOf($source)] = $this->serializer->normalize($settings);
    }
    \ksort($all);

    return $all;
  }

}

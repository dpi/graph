<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal\Command\DrupalGraphLoadCommand;
use Dpi\Graph\Bridge\Drupal\DependencyInjection\DrupalServiceRegistrar;
use Dpi\Graph\Bridge\Drupal\Field\TextField;
use Dpi\Graph\Bridge\Drupal\Html\FormattedText;
use Dpi\Graph\Console\Command\GraphBenchCommand;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\graph\Cache\BufferedCacheBackend;
use Drupal\graph\Cache\GraphLoading;
use Drupal\graph\Cache\LoadingCacheBackend;
use Drupal\graph\Command\GraphSeedCommand;
use Drupal\graph\EventSubscriber\GraphLoadingSubscriber;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Tests the caches of a graph load command.
 *
 * While `graph:seed`, `graph:load` or `graph:bench` runs, the entity cache is read but not written to. Deletes still
 * reach the entity cache. The filtered text of formatted text fields is kept in the formatted text cache bin.
 */
#[CoversClass(GraphLoading::class)]
#[CoversClass(GraphLoadingSubscriber::class)]
#[CoversClass(LoadingCacheBackend::class)]
#[CoversClass(FormattedText::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphLoadingTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'entity_test', 'pinto', 'graph'];

  /**
   * The formatted text field `body` of entity_test.
   */
  private TextField $body;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installConfig(['graph']);
    $this->body = new TextField(name: 'body', translatable: FALSE, properties: ['value']);

    // The `basic` format, with filter_url and filter_htmlcorrector, and a body field of any number of texts.
    FilterFormat::create([
      'format' => 'basic',
      'name' => 'Basic',
      'filters' => [
        'filter_url' => ['status' => TRUE],
        'filter_htmlcorrector' => ['status' => TRUE],
      ],
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'entity_test',
      'type' => 'text_long',
      'cardinality' => FieldStorageConfig::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'entity_test', 'bundle' => 'entity_test'])->save();
  }

  /**
   * Tests that a load command skips writes to the entity cache, and deletes still reach the entity cache.
   */
  public function testEntityCache(): void {
    // The user entity type has a persistent cache. The entity_test entity type does not.
    $user = User::create(['name' => 'Before']);
    $user->save();
    $id = (int) $user->id();
    $cid = 'values:user:' . $id;
    $storage = $this->container->get('entity_type.manager')->getStorage('user');
    $cache = $this->container->get('cache.entity');
    self::assertInstanceOf(LoadingCacheBackend::class, $cache);

    // Outside a load command, a load writes to the entity cache.
    $storage->resetCache([$id]);
    $storage->load($id);
    self::assertNotFalse($cache->get($cid));

    $seed = $this->seedCommand();
    $this->start($seed);

    // A save deletes the entry, and the next load does not write the entry again.
    $user->set('name', 'After')->save();
    self::assertFalse($cache->get($cid));
    $storage->resetCache([$id]);
    $loaded = $storage->load($id);
    self::assertSame('After', $loaded?->label());
    self::assertFalse($cache->get($cid));

    // Once the command ends, a load writes to the entity cache again.
    $this->terminate($seed);
    $storage->resetCache([$id]);
    $storage->load($id);
    self::assertNotFalse($cache->get($cid));
  }

  /**
   * Tests that a cache tag invalidation reaches the entity cache during a load command.
   *
   * Entity storage clears the cached revisions of an entity by the `{type}:{id}:revisions` cache tag.
   */
  public function testEntityCacheTags(): void {
    $cache = $this->container->get('cache.entity');
    $cache->set('revision', 'cached', CacheBackendInterface::CACHE_PERMANENT, ['user:1:revisions']);
    $this->start($this->seedCommand());

    $this->container->get('cache_tags.invalidator')->invalidateTags(['user:1:revisions']);
    self::assertFalse($cache->get('revision'));
  }

  /**
   * Tests that only the graph load commands enable the loading state, until the command ends.
   *
   * The load commands are `graph:seed`, `graph:load` and `graph:bench`.
   */
  public function testCommands(): void {
    $loading = $this->container->get(GraphLoading::class);

    $this->start(new Command('cache:rebuild'));
    self::assertFalse($loading->isEnabled());

    foreach ([
      $this->seedCommand(),
      $this->container->get(DrupalGraphLoadCommand::class),
      $this->container->get(GraphBenchCommand::class),
    ] as $command) {
      $this->start($command);
      self::assertTrue($loading->isEnabled(), (string) $command->getName());
      $this->terminate($command);
      self::assertFalse($loading->isEnabled(), (string) $command->getName());
    }
  }

  /**
   * Tests that the filtered text of a formatted text field is kept in the formatted text cache bin.
   *
   * The filters that never change a URL are skipped: filter_htmlcorrector would close the paragraph. The renderer runs
   * every filter, so the open paragraph tells the cached text from the output of the renderer.
   */
  public function testFormattedText(): void {
    $entity = $this->entityWithBody('See https://example.com/a <p>open');
    $filtered = 'See <a href="https://example.com/a">https://example.com/a</a> <p>open';
    $rendered = $filtered . '</p>';

    // filter_url makes the link.
    self::assertSame([$filtered], $this->filter($this->container->get(FormattedText::class), $entity));

    // Without the entity type manager, the text goes through the renderer, unless the text is in the bin under the
    // buffer. The bin buffers the output until write().
    self::assertSame([$rendered], $this->filter($this->rendering(), $entity));
    $this->bin()->write();
    self::assertSame([$filtered], $this->filter($this->rendering(), $entity));

    // Saving the format clears the cached text by the format cache tag.
    FilterFormat::load('basic')?->save();
    self::assertSame([$rendered], $this->filter($this->rendering(), $entity));

    // The output of the renderer is not cached.
    self::assertSame([$filtered], $this->filter($this->filtering(), $entity));
  }

  /**
   * Tests that the buffered output is written when a graph load command ends.
   */
  public function testFormattedTextTerminate(): void {
    $entity = $this->entityWithBody('Text 1 <p>open');
    $seed = $this->seedCommand();
    $this->start($seed);
    $this->filter($this->container->get(FormattedText::class), $entity);
    self::assertSame(['Text 1 <p>open</p>'], $this->filter($this->rendering(), $entity));

    $this->terminate($seed);
    self::assertSame(['Text 1 <p>open'], $this->filter($this->rendering(), $entity));
  }

  /**
   * Creates an entity_test entity with a body of the `basic` format, one item per text.
   */
  private function entityWithBody(string ...$texts): EntityTest {
    $entity = EntityTest::create(['body' => \array_map(static fn (string $text): array => ['value' => $text, 'format' => 'basic'], $texts)]);
    $entity->save();

    return $entity;
  }

  /**
   * Filters the body of an entity.
   *
   * @phpstan-return list<string>
   */
  private function filter(FormattedText $formattedText, EntityTest $entity): array {
    return \iterator_to_array($formattedText->of($this->body, $entity), FALSE);
  }

  /**
   * Creates a FormattedText that filters through the renderer, with the bin under the buffer of the formatted text bin.
   *
   * The output of the FormattedText tells whether the text was written to the bin.
   */
  private function rendering(): FormattedText {
    $written = $this->container->get('cache_factory')->get('graph_formatted_text');
    return new FormattedText($this->container->get('renderer'), NULL, $written);
  }

  /**
   * Creates a FormattedText that runs the filters itself, with the formatted text cache bin.
   */
  private function filtering(): FormattedText {
    return new FormattedText($this->container->get('renderer'), $this->container->get('entity_type.manager'), $this->bin());
  }

  private function bin(): BufferedCacheBackend {
    $bin = $this->container->get(DrupalServiceRegistrar::FORMATTED_TEXT_CACHE_BIN);
    \assert($bin instanceof BufferedCacheBackend);
    return $bin;
  }

  /**
   * Dispatches the console event of a command starting.
   */
  private function start(Command $command): void {
    $this->container->get('event_dispatcher')->dispatch(new ConsoleCommandEvent($command, new ArrayInput([]), new NullOutput()), ConsoleEvents::COMMAND);
  }

  /**
   * Dispatches the console event of a command ending.
   */
  private function terminate(Command $command): void {
    $this->container->get('event_dispatcher')->dispatch(new ConsoleTerminateEvent($command, new ArrayInput([]), new NullOutput(), 0), ConsoleEvents::TERMINATE);
  }

  private function seedCommand(): GraphSeedCommand {
    return new GraphSeedCommand(
      $this->container->get('entity_type.manager'),
      $this->container->get(DrupalGraphLoadCommand::class),
      $this->container->get('event_dispatcher'),
    );
  }

}

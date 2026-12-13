<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Form\FormState;
use Drupal\graph\Entity\Graph;
use Drupal\graph\EventSubscriber\GraphConnectionsSubscriber;
use Drupal\graph\Form\GraphListenersForm;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Tests that the entity source listeners use the entity source dispatchers.
 *
 * The listeners do not listen on the Drupal dispatcher. There is one dispatcher per graph namespace, with the features
 * the graph enables, and the site dispatcher, with every feature that any graph enables. A feature that no graph
 * enables is disabled. The Features page enables features per graph.
 */
#[CoversClass(Bridge\DependencyInjection\EntityGraphListenersPass::class)]
#[CoversClass(GraphListenersForm::class)]
#[CoversClass(GraphConnectionsSubscriber::class)]
#[CoversClass(Bridge\Source\EntityGraphDispatcherLocator::class)]
#[CoversClass(Bridge\Source\CurrentNamespaceDispatcher::class)]
#[CoversClass(Bridge\DependencyInjection\NamespaceSettings::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EntityGraphListenersTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
  }

  /**
   * Tests that with no graph, every feature is disabled and no listener is registered.
   *
   * The Features page still lists the features, and a message links to adding a graph.
   */
  public function testNoGraph(): void {
    foreach (Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES as $class) {
      self::assertNotContains($class, $this->container->getServiceIds());
    }

    $form = $this->container->get('form_builder')->getForm(GraphListenersForm::class);
    // Read the messages before rendering, as rendering shows the messages and empties the messenger.
    $warnings = \array_map('strval', $this->container->get('messenger')->messagesByType('warning'));
    self::assertCount(1, $warnings);
    self::assertStringContainsString('<a href="/admin/config/graph/graphs/add">Add a graph</a>', $warnings[0]);
    $html = (string) $this->render($form);
    self::assertStringContainsString('<code>media-embed</code>', $html);
    self::assertStringNotContainsString('type="checkbox"', $html);
  }

  /**
   * The listeners are only on the source dispatcher.
   */
  public function testSourceDispatcher(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    $this->container->get('kernel')->rebuildContainer();

    $source = $this->container->get(Bridge\Source\EntityGraphSource::class);
    // The source dispatches on the current dispatcher of the locator, which is the site dispatcher outside in().
    self::assertInstanceOf(Bridge\Source\CurrentNamespaceDispatcher::class, (new \ReflectionProperty(Bridge\Source\EntityGraphSource::class, 'eventDispatcher'))->getValue($source));
    $sourceDispatcher = $this->container->get(Bridge\DependencyInjection\EntityGraphListenersPass::DISPATCHER);
    $drupalDispatcher = $this->container->get('event_dispatcher');

    self::assertInstanceOf(EventDispatcherInterface::class, $sourceDispatcher);
    $locator = $this->container->get(Bridge\Source\EntityGraphDispatcherLocator::class);
    self::assertInstanceOf(Bridge\Source\EntityGraphDispatcherLocator::class, $locator);
    self::assertSame($locator->current(), $sourceDispatcher);
    self::assertNotSame($drupalDispatcher, $sourceDispatcher);

    // The graph enables the features enabled by default. The owner, bundle, entity-display-config, authorship,
    // rendered-page and rendered-view-modes features are not enabled by default.
    foreach (Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES as $id => $class) {
      foreach (\array_column(Bridge\DependencyInjection\EntityGraphListenersPass::listeners($class), 'event') as $event) {
        if (\in_array($id, [Bridge\Source\EventListener\OwnerListener::ID, Bridge\Source\EventListener\BundleListener::ID, Bridge\Source\EventListener\EntityDisplayConfigListener::ID, Bridge\Source\EventListener\AuthorshipListener::ID, Bridge\Source\EventListener\RenderedPageListener::ID, Bridge\Source\EventListener\RenderedViewModesListener::ID], TRUE)) {
          self::assertNotContains($class, self::listenerClasses($sourceDispatcher, $event));
        }
        else {
          self::assertContains($class, self::listenerClasses($sourceDispatcher, $event), \sprintf('%s listens to %s on the source dispatcher.', $class, $event));
        }
        self::assertNotContains($class, self::listenerClasses($drupalDispatcher, $event), \sprintf('%s does not listen to %s on Drupal\'s dispatcher.', $class, $event));
      }
    }
  }

  /**
   * Tests that each feature says what the feature finds, and has a checkbox per graph.
   *
   * The checkboxes are below a row across the graph columns.
   */
  public function testDescriptions(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    Graph::create(['id' => 'preview', 'label' => 'Preview', 'connection' => 'drupal', 'namespace' => 'preview'])->setListeners([Bridge\Source\EventListener\AuthorshipListener::ID])->save();

    $form = $this->container->get('form_builder')->getForm(GraphListenersForm::class);
    $html = (string) $this->render($form);
    // In the header, above the graph labels, before the feature column.
    self::assertMatchesRegularExpression('#<thead>.*<th[^>]*colspan="2"[^>]*>\s*Graphs\s*</th>\s*<th[^>]*>\s*Feature\s*</th>.*</thead>#s', $html);
    self::assertMatchesRegularExpression('#<th[^>]*>\s*Preview\s*</th>\s*<th[^>]*>\s*Site\s*</th>\s*<th[^>]*>\s*</th>#', $html);
    self::assertMatchesRegularExpression('#id="edit-listeners-media-embed-site".*<span class="graph-feature__id"><code>media-embed</code></span>#s', $html);
    self::assertStringNotContainsString('<label class="graph-feature__id"', $html);
    foreach (Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES as $id => $class) {
      $description = Bridge\Source\EventListener\AsEntityGraphListener::of($class)?->description;
      self::assertNotEmpty($description, $class);
      self::assertStringContainsString($description, $html);
      self::assertStringContainsString('<span class="graph-feature__id"><code>' . $id . '</code></span>', $html);
      self::assertStringContainsString('id="edit-listeners-' . $id . '-site"', $html);
      self::assertStringContainsString('id="edit-listeners-' . $id . '-preview"', $html);
    }
    self::assertStringContainsString('<code>MediaEmbedListener</code>', $html);
    // Each checkbox is checked when the graph enables the feature.
    self::assertMatchesRegularExpression('#<input[^>]*id="edit-listeners-media-embed-site"[^>]*checked="checked"#', $html);
    self::assertDoesNotMatchRegularExpression('#<input[^>]*id="edit-listeners-media-embed-preview"[^>]*checked="checked"#', $html);
    self::assertDoesNotMatchRegularExpression('#<input[^>]*id="edit-listeners-authorship-site"[^>]*checked="checked"#', $html);
    self::assertMatchesRegularExpression('#<input[^>]*id="edit-listeners-authorship-preview"[^>]*checked="checked"#', $html);
    // Layout Builder and Text are not enabled here, Dom is loaded, and Dynamic Entity Reference is installed.
    self::assertMatchesRegularExpression('#graph-feature__status--missing">\s*<code>layout_builder</code>: missing#', $html);
    self::assertMatchesRegularExpression('#graph-feature__status--missing">\s*<code>text</code>: missing#', $html);
    self::assertMatchesRegularExpression('#graph-feature__status--met">\s*<code>ext-dom</code>: met#', $html);
    self::assertMatchesRegularExpression('#graph-feature__status--installed">\s*<code>dynamic_entity_reference</code> \(<code>drupal/dynamic_entity_reference</code>\): installed, not enabled#', $html);
  }

  /**
   * Tests that the form saves the features each graph enables.
   *
   * The rebuilt container has a feature only while a graph enables the feature.
   */
  public function testForm(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    $this->container->get('kernel')->rebuildContainer();

    $values = [];
    foreach (\array_diff(Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), [Bridge\Source\EventListener\MediaEmbedListener::ID]) as $id) {
      $values[$id]['site'] = 1;
    }
    $values[Bridge\Source\EventListener\AuthorshipListener::ID]['site'] = 1;
    // A programmed submission without a checkbox value keeps the checkbox default: unchecked, as 0.
    $values[Bridge\Source\EventListener\MediaEmbedListener::ID]['site'] = 0;
    $form_state = (new FormState())->setValues(['listeners' => $values]);
    $this->container->get('form_builder')->submitForm(GraphListenersForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    $site = Graph::load('site');
    self::assertInstanceOf(Graph::class, $site);
    self::assertContains(Bridge\Source\EventListener\AuthorshipListener::ID, $site->listeners());
    self::assertNotContains(Bridge\Source\EventListener\MediaEmbedListener::ID, $site->listeners());
    // One message for each enabled or disabled feature, and one message to rebuild the graph.
    $messenger = $this->container->get('messenger');
    self::assertSame([
      'Enabled the <em class="placeholder">authorship</em> feature for <em class="placeholder">Site</em>.',
      'Disabled the <em class="placeholder">media-embed</em> feature for <em class="placeholder">Site</em>.',
    ], \array_map('strval', $messenger->messagesByType('status')));
    self::assertSame(['Rebuild the graph with <code>dr graph:seed</code> so that it reflects these changes.'], \array_map('strval', $messenger->messagesByType('warning')));

    $kernel = $this->container->get('kernel');
    self::assertTrue((new \ReflectionProperty($kernel, 'containerNeedsRebuild'))->getValue($kernel));
    $kernel->rebuildContainer();
    self::assertNotContains(Bridge\Source\EventListener\MediaEmbedListener::class, $this->container->getServiceIds());
    self::assertContains(Bridge\Source\EventListener\AuthorshipListener::class, $this->container->getServiceIds());

    // Deleting the graph disables every feature.
    $site->delete();
    $kernel->rebuildContainer();
    self::assertNotContains(Bridge\Source\EventListener\AuthorshipListener::class, $this->container->getServiceIds());
  }

  /**
   * Tests that the namespace of each graph has a separate dispatcher.
   *
   * The dispatcher is found by the graph connection and namespace, and has the features the graph enables. The site
   * dispatcher has every feature that any graph enables.
   */
  public function testNamespaceDispatchers(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    $graph = Graph::create(['id' => 'preview', 'label' => 'Preview', 'connection' => 'drupal', 'namespace' => 'preview', 'sources' => ['drupal-entities']]);
    $graph->setListeners([Bridge\Source\EventListener\AuthorshipListener::ID, Bridge\Source\EventListener\ReferenceFieldListener::ID, Bridge\Source\EventListener\LocalFilesListener::ID])->save();
    $kernel = $this->container->get('kernel');
    self::assertTrue((new \ReflectionProperty($kernel, 'containerNeedsRebuild'))->getValue($kernel));
    $kernel->rebuildContainer();

    $locator = $this->container->get(Bridge\Source\EntityGraphDispatcherLocator::class);
    self::assertInstanceOf(Bridge\Source\EntityGraphDispatcherLocator::class, $locator);
    self::assertTrue($locator->has('drupal', 'preview'));
    self::assertTrue($locator->has('drupal', NULL));
    self::assertFalse($locator->has('drupal', 'other'));
    self::assertSame($this->container->get(Bridge\DependencyInjection\EntityGraphListenersPass::DISPATCHER), $locator->default());
    self::assertSame($locator->default(), $locator->get('drupal', 'other'));
    self::assertSame($this->container->get(Bridge\DependencyInjection\EntityGraphListenersPass::DISPATCHER . '.drupal:preview'), $locator->get('drupal', 'preview'));

    $own = $locator->get('drupal', 'preview');
    self::assertInstanceOf(EventDispatcherInterface::class, $own);
    $site = $locator->default();
    self::assertInstanceOf(EventDispatcherInterface::class, $site);
    self::assertNotContains(Bridge\Source\EventListener\MediaEmbedListener::class, self::listenerClasses($own, Bridge\Source\Event\CollectRevisionEvent::class));
    self::assertContains(Bridge\Source\EventListener\MediaEmbedListener::class, self::listenerClasses($site, Bridge\Source\Event\CollectRevisionEvent::class));
    self::assertContains(Bridge\Source\EventListener\AuthorshipListener::class, self::listenerClasses($own, Bridge\Source\Event\CollectRevisionEvent::class));
    self::assertContains(Bridge\Source\EventListener\AuthorshipListener::class, self::listenerClasses($site, Bridge\Source\Event\CollectRevisionEvent::class));
    $connections = $locator->get('drupal', NULL);
    self::assertInstanceOf(EventDispatcherInterface::class, $connections);
    self::assertNotContains(Bridge\Source\EventListener\AuthorshipListener::class, self::listenerClasses($connections, Bridge\Source\Event\CollectRevisionEvent::class));
    self::assertContains(Bridge\Source\EventListener\ReferenceFieldListener::class, self::listenerClasses($own, Bridge\Source\Event\CollectRevisionEvent::class));
    // The file systems are collected on the site dispatcher only.
    self::assertContains(Bridge\Source\EventListener\LocalFilesListener::class, self::listenerClasses($site, Bridge\Source\Event\CollectFileSystemsEvent::class));
    self::assertNotContains(Bridge\Source\EventListener\LocalFilesListener::class, self::listenerClasses($own, Bridge\Source\Event\CollectFileSystemsEvent::class));

    // Within in(), the namespace dispatcher is current, then the site dispatcher again. When nested, the inner
    // dispatcher is current until the inner call ends.
    self::assertSame($site, $locator->current());
    self::assertSame($own, $locator->in('drupal', 'preview', static fn (): EventDispatcherInterface => $locator->current()));
    self::assertSame([$site, $own], $locator->in('drupal', 'preview', static fn (): array => [$locator->in('drupal', 'other', $locator->current(...)), $locator->current()]));
    self::assertSame($site, $locator->current());
    try {
      $locator->in('drupal', 'preview', static fn () => throw new \RuntimeException());
    }
    catch (\RuntimeException) {
    }
    self::assertSame($site, $locator->current());
  }

  /**
   * Gets the classes of the listeners to an event.
   *
   * @phpstan-return list<class-string>
   */
  private static function listenerClasses(EventDispatcherInterface $dispatcher, string $event): array {
    return \array_map(
      static fn (mixed $listener): ?string => \is_array($listener) && \is_object($listener[0]) ? $listener[0]::class : NULL,
      $dispatcher->getListeners($event),
    )
      |> \array_filter(...)
      |> \array_values(...);
  }

}

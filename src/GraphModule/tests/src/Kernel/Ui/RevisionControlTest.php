<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Algorithm\Reachable\Reachable;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormState;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Form\GraphEntitiesForm;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Controller\GraphNeighborhoodController;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Ui\Tab\ApplicableStates;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\Tests\graph\Double\CountingGraphStore;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;

/**
 * Tests the revision control of the Graph tab: Past, Current and Future.
 *
 * The article used a hero image, then a newer revision replaced the image with another. The tab, the tables and the
 * map all follow the revision state chosen in the control.
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(ApplicableStates::class)]
#[CoversClass(GraphNeighborhoodController::class)]
#[CoversClass(GraphRevisions::class)]
#[CoversClass(UiPinto\RevisionControl\RevisionControl::class)]
#[CoversClass(GraphEntitiesForm::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class RevisionControlTest extends GraphTabTestBase {

  use SchemaCheckTestTrait;

  /**
   * The image the newer revision of the article uses.
   */
  private MediaInterface $newImage;

  /**
   * The store that counts the searches of the tab, once a test counts them.
   */
  private ?CountingGraphStore $counting = NULL;

  protected function setUp(): void {
    parent::setUp();
    $this->newImage = $this->createImage('new.jpg');
    $article = Node::load($this->article->id());
    self::assertInstanceOf(Node::class, $article);
    $article->set('field_hero', $this->newImage)->setNewRevision();
    $article->save();
    $this->article = $article;
    $this->graph->drop();
    $this->graph->ensureSchema();
    $this->build();
  }

  /**
   * Tests that the Uses table lists what the chosen revision state uses.
   */
  public function testUses(): void {
    self::assertSame(['new.jpg'], $this->images(Bridge\Revision\RevisionState::Current));
    self::assertSame(['new.jpg'], $this->images(Bridge\Revision\RevisionState::Future));
    self::assertSame(['hero.jpg'], $this->images(Bridge\Revision\RevisionState::Past));
  }

  /**
   * Tests that the control has a link per recorded state that swaps the tab in place, with Current chosen.
   */
  public function testControl(): void {
    $control = $this->tab(Bridge\Revision\RevisionState::Current)->control;
    self::assertNotNull($control);
    self::assertSame([Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future], \array_column($control->options, 'state'));
    self::assertSame(['Past', 'Current', 'Future'], \array_map(\strval(...), \array_column($control->options, 'label')));
    self::assertSame([FALSE, TRUE, FALSE], \array_column($control->options, 'current'));
    self::assertSame([TRUE, TRUE, FALSE], \array_column($control->options, 'available'), 'No draft: no future revision');
    foreach (\array_filter($control->options, static fn (UiPinto\RevisionControl\RevisionOption $option): bool => $option->available) as $option) {
      self::assertStringContainsString('revision=' . $option->state->value, $option->url);
      $htmx = (string) $option->htmx;
      self::assertStringContainsString('data-hx-target="#' . UiPinto\GraphTab::HTML_ID . '"', $htmx);
      self::assertStringContainsString('data-hx-push-url="true"', $htmx);
      self::assertStringContainsString(UiPinto\RevisionControl\RevisionControl::HEADER_VALUE, $htmx);
    }

    $page = $this->page($this->article);
    $html = (string) $this->container->get('renderer')->renderInIsolation($page);
    // The library of the control depends on htmx.
    $libraries = $this->container->get('library.dependency_resolver')->getLibrariesWithDependencies($page['#attached']['library'] ?? []);
    self::assertContains('core/drupal.htmx', $libraries);
    self::assertStringContainsString('id="' . UiPinto\GraphTab::HTML_ID . '"', $html);
    self::assertStringContainsString('data-graph-revision-control', $html);
    // An unavailable state is not a link, so it cannot be focused.
    self::assertStringContainsString('<span class="graph-revision-control__option graph-revision-control__option--unavailable" title="There are no future revisions, and no future revision uses this." data-revision="future" aria-disabled="true">Future</span>', $html);
    self::assertStringNotContainsString('revision=future', $html);
  }

  /**
   * Tests that an entity saved once has only Current, and a state that does not apply shows Current.
   */
  public function testUnavailable(): void {
    $node = Bridge\Node\DrupalEntityNode::fromEntity($this->page);
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $tab = $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class)->tab($node, $this->presetFor($node), Bridge\Revision\RevisionState::Past);

    self::assertNotNull($tab->control);
    self::assertSame([FALSE, TRUE, FALSE], \array_column($tab->control->options, 'available'));
    self::assertSame([FALSE, TRUE, FALSE], \array_column($tab->control->options, 'current'), 'Past does not apply: Current');
    self::assertSame('There are no past revisions, and no past revision uses this.', (string) $tab->control->options[0]->description);
    self::assertSame(Bridge\Revision\RevisionState::Current->value, $tab->map->revision ?? Bridge\Revision\RevisionState::Current->value);
  }

  /**
   * Tests that a state applies to an entity saved once when the entity is used in that state.
   *
   * Only an older revision of the article uses the first image, so the image has Past, which lists the article. Only a
   * draft of the article uses the third image, so that image has Future. The image the current revision uses has
   * neither.
   */
  public function testUsedBy(): void {
    $draftImage = $this->createImage('draft.jpg');
    $draft = Node::load($this->article->id());
    self::assertInstanceOf(Node::class, $draft);
    $draft->set('field_hero', $draftImage)->setNewRevision();
    $draft->isDefaultRevision(FALSE);
    $draft->save();
    $this->graph->drop();
    $this->graph->ensureSchema();
    $this->build();

    $available = fn (MediaInterface $image, Bridge\Revision\RevisionState $state): array => \array_column($this->tabOf($image, $state)->control->options ?? [], 'available');
    self::assertSame([TRUE, TRUE, FALSE], $available($this->image, Bridge\Revision\RevisionState::Current), 'Used by a past revision');
    self::assertSame([FALSE, TRUE, TRUE], $available($draftImage, Bridge\Revision\RevisionState::Current), 'Used by a draft');
    // The draft no longer uses the image, so only the current revision uses the image.
    self::assertSame([FALSE, TRUE, FALSE], $available($this->newImage, Bridge\Revision\RevisionState::Current), 'Removed by a draft');

    $past = $this->tabOf($this->image, Bridge\Revision\RevisionState::Past);
    self::assertSame([TRUE, FALSE, FALSE], \array_column($past->control->options ?? [], 'current'));
    self::assertStringContainsString((string) $this->article->label(), $this->html($past->usedBy->table));
    self::assertStringNotContainsString((string) $this->article->label(), $this->html($this->tabOf($this->image, Bridge\Revision\RevisionState::Current)->usedBy->table));
    self::assertStringContainsString((string) $this->article->label(), $this->html($this->tabOf($draftImage, Bridge\Revision\RevisionState::Future)->usedBy->table));
  }

  /**
   * Tests that the tab runs each search once, and counts no past usage of a node without a past edge.
   *
   * The Current tab of the page runs two searches for the tables and two for the Current counts. No past revision and
   * no future revision has an edge of the page, so the Past counts and the Future counts are not searched for. A past
   * revision of the article uses the first image, so the tab of the image also runs two searches for the Past counts.
   * The Past tab of the image shows the Past counts, and does not search for the Current counts.
   */
  public function testSearches(): void {
    self::assertSame(4, $this->searches($this->page, Bridge\Revision\RevisionState::Current));
    self::assertSame(4, $this->searches($this->page, Bridge\Revision\RevisionState::Future), 'Future does not apply: Current');
    self::assertSame(6, $this->searches($this->image, Bridge\Revision\RevisionState::Current));
    self::assertSame(4, $this->searches($this->image, Bridge\Revision\RevisionState::Past), 'The Past counts decide, and are shown');
  }

  /**
   * Tests that a default graph recording one state has no control, and an unknown or unrecorded state is Current.
   */
  public function testRecorded(): void {
    $graph = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal']);
    $settings = $this->container->get(GraphSourceSettings::class);
    $settings->set($graph, Bridge\Source\EntityGraphSource::class, new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future)))->save();
    $this->config('graph.settings')->set('default-graph', 'site')->save();
    $control = $this->container->get(GraphRevisions::class);
    self::assertFalse($control->defaultGraphStates()->has(Bridge\Revision\RevisionState::Past));
    self::assertSame(Bridge\Revision\RevisionState::Current, $control->fromQuery('past'));
    self::assertSame(Bridge\Revision\RevisionState::Current, $control->fromQuery('nonsense'));
    self::assertSame(Bridge\Revision\RevisionState::Future, $control->fromQuery('future'));
    self::assertSame([Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future], \array_column($this->tab(Bridge\Revision\RevisionState::Current)->control->options ?? [], 'state'));

    $settings->set($graph, Bridge\Source\EntityGraphSource::class, new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::none()))->save();
    self::assertNull($this->tab(Bridge\Revision\RevisionState::Current)->control, 'Current only: no control');
  }

  /**
   * Tests that the map endpoint follows the revision state.
   */
  public function testNeighborhood(): void {
    $this->setUpCurrentUser([], ['access content', 'view media', 'view entity graph', GraphTabAccess::MAP_PERMISSION]);
    $hero = (string) Bridge\Node\DrupalEntityNode::fromEntity($this->image)->id();
    $new = (string) Bridge\Node\DrupalEntityNode::fromEntity($this->newImage)->id();

    $default = $this->neighborhood('');
    self::assertContains($new, $default);
    self::assertNotContains($hero, $default);
    $past = $this->neighborhood('past');
    self::assertContains($hero, $past);
    self::assertNotContains($new, $past);
    self::assertSame($default, $this->neighborhood('nonsense'), 'Unknown: Current');
  }

  /**
   * Tests that the Entities page saves the default revision states, and the revision states of a customised graph.
   *
   * Current is always saved. The entity settings of a graph are removed when the graph is no longer customised.
   */
  public function testEntitiesForm(): void {
    $settings = $this->container->get(GraphSourceSettings::class);
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    $states = static fn (?Bridge\Source\EntitySettings $entities): ?array => $entities?->revisions->values();
    self::assertSame(['current', 'future'], $states($settings->default(Bridge\Source\EntityGraphSource::class)), 'No past revisions are recorded by default');
    self::assertNull($settings->of($this->graph(), Bridge\Source\EntityGraphSource::class), 'A new graph uses the default entity settings');

    // The default states. NULL unchecks a checkbox when a form is submitted from code.
    $this->submitEntities(['past' => 1, 'current' => NULL, 'future' => NULL], NULL);
    self::assertSame(['past', 'current'], $states($settings->default(Bridge\Source\EntityGraphSource::class)), 'Current cannot be turned off');
    self::assertSame(['drupal-entities' => ['revisions' => ['past', 'current']]], $this->config('graph.settings')->get('source-settings'));
    self::assertNull($settings->of($this->graph(), Bridge\Source\EntityGraphSource::class));
    $this->assertConfigSchemaByName('graph.settings');

    // The states of a customised graph replace the default states.
    $this->submitEntities(['past' => 1, 'current' => NULL, 'future' => NULL], ['past' => NULL, 'current' => NULL, 'future' => 1]);
    self::assertSame(['current', 'future'], $states($settings->of($this->graph(), Bridge\Source\EntityGraphSource::class)));
    self::assertSame(['drupal-entities' => ['revisions' => ['current', 'future']]], $this->config('graph.graph.site')->get('source-settings'));
    self::assertSame(['past', 'current'], $states($settings->default(Bridge\Source\EntityGraphSource::class)));
    $this->assertConfigSchemaByName('graph.graph.site');

    // A graph that is no longer customised uses the default states.
    $this->submitEntities(['past' => 1, 'current' => NULL, 'future' => NULL], NULL);
    self::assertNull($settings->of($this->graph(), Bridge\Source\EntityGraphSource::class));
    self::assertSame([], $this->config('graph.graph.site')->get('source-settings'));
  }

  /**
   * Submits the Entities page.
   *
   * @param array<string, int|null> $default
   *   The value of the box of each default revision state, keyed by state.
   * @param array<string, int|null>|null $site
   *   The value of the box of each revision state of the `site` graph, keyed by state. NULL for a graph that is not
   *   customised.
   */
  private function submitEntities(array $default, ?array $site): void {
    $form_state = (new FormState())->setValues([
      'revisions' => $default,
      'graphs' => ['site' => ['override' => $site === NULL ? NULL : 1, 'revisions' => $site ?? ['past' => NULL, 'current' => NULL, 'future' => NULL]]],
    ]);
    $this->container->get('form_builder')->submitForm(GraphEntitiesForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
  }

  /**
   * Loads the `site` graph.
   */
  private function graph(): Graph {
    $graph = Graph::load('site');
    self::assertInstanceOf(Graph::class, $graph);

    return $graph;
  }

  /**
   * Gets the Graph tab of the article in a revision state.
   */
  private function tab(Bridge\Revision\RevisionState $state): UiPinto\GraphTab {
    return $this->tabOf($this->article, $state);
  }

  /**
   * Gets the Graph tab of an entity in a revision state.
   */
  private function tabOf(ContentEntityInterface $entity, Bridge\Revision\RevisionState $state): UiPinto\GraphTab {
    $node = Bridge\Node\DrupalEntityNode::fromEntity($entity);
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);

    return $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class)->tab($node, $this->presetFor($node), $state);
  }

  /**
   * Builds the Graph tab of an entity in a revision state, and counts the Reachable searches.
   */
  private function searches(ContentEntityInterface $entity, Bridge\Revision\RevisionState $state): int {
    $node = Bridge\Node\DrupalEntityNode::fromEntity($entity);
    // The services of the tab are built once, so every tab is built with the same counting store.
    $graph = $this->counting ??= new CountingGraphStore($this->graph);
    $graph->algorithms = [];
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($graph));
    $this->container->set(GraphStoreInterface::class, $graph);
    $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class)->tab($node, $this->presetFor($node), $state);

    return $graph->count(Reachable::class);
  }

  /**
   * Gets the images that the article uses in a revision state, from the Uses table.
   *
   * @return list<string>
   *   The labels of the images.
   */
  private function images(Bridge\Revision\RevisionState $state): array {
    $html = $this->html($this->tab($state)->uses->table);
    return \array_filter(['hero.jpg', 'new.jpg'], static fn (string $label): bool => \str_contains($html, $label)) |> \array_values(...);
  }

  /**
   * Gets the ids of the nodes on the map of the article, for a value of `?revision=`.
   *
   * The arguments of the controller come from the argument resolver of the site, as for a request.
   *
   * @return list<string>
   *   The node ids.
   */
  private function neighborhood(string $revision): array {
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->container->set(GraphNeighborhoodController::class, NULL);
    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(GraphNeighborhoodController::class);
    $node = Bridge\Node\DrupalEntityNode::fromEntity($this->article);
    $request = Request::create('/', 'GET', [GraphRevisions::QUERY => $revision]);
    $request->attributes->add(['id' => (string) $node->id(), 'preset' => $this->presetFor($node)]);
    $resolver = $this->container->get('http_kernel.controller.argument_resolver');
    self::assertInstanceOf(ArgumentResolverInterface::class, $resolver);
    $content = $controller(...$resolver->getArguments($request, $controller))->getContent();
    self::assertIsString($content);
    $data = \json_decode($content, TRUE, flags: \JSON_THROW_ON_ERROR);
    self::assertIsArray($data);
    self::assertIsArray($data['nodes'] ?? NULL);
    $ids = \array_map(static fn (mixed $node): string => \is_array($node) && \is_string($node['id'] ?? NULL) ? $node['id'] : '', $data['nodes']);
    \sort($ids);
    return $ids;
  }

}

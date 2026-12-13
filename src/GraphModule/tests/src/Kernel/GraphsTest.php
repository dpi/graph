<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Form\FormState;
use Drupal\graph\Entity\Form\GraphForm;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Entity\ListBuilder\GraphListBuilder;
use Drupal\graph\Settings\GraphSources;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\Neo4jAdapterTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests graphs, the graph form, and the Graphs page.
 *
 * The tests cover the saved config, the form validation, the Graphs page rows, and the default graph choice.
 */
#[CoversClass(Graph::class)]
#[CoversClass(GraphForm::class)]
#[CoversClass(GraphListBuilder::class)]
#[CoversClass(GraphSources::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphsTest extends KernelTestBase {

  use Neo4jAdapterTrait;

  private const CONNECTIONS = [
    'neo4j' => 'bolt://neo4j:secret@nowhere.invalid:7687',
    'sqlite' => 'sqlite:///nowhere/graph.db',
  ];

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
    // The default store, which the Graph operation of a row builds, needs no server.
    $this->config('graph.settings')->set('default-connection', 'drupal')->save();
    $this->setSetting('graph', ['connections' => self::CONNECTIONS]);
    $this->container->get('kernel')->rebuildContainer();
  }

  /**
   * Tests that installing the module adds the `site` graph and makes the graph the default.
   *
   * The `site` graph has the site sources, is in the default connection, and is kept up to date as content is saved.
   * The graph is not added when installing from config.
   */
  public function testInstall(): void {
    $this->container->get('module_handler')->loadInclude('graph', 'install');
    \graph_install(TRUE);
    self::assertNull(Graph::load('site'));

    \graph_install(FALSE);
    $site = $this->container->get('entity_type.manager')->getStorage('graph')->load('site');
    self::assertInstanceOf(Graph::class, $site);
    // The default connection, as chosen in setUp().
    self::assertSame('drupal', $site->connection());
    self::assertNull($site->namespace());
    self::assertSame(['filesystem', 'drupal-entities', 'drupal-menus', 'drupal-blocks'], $site->sources());
    self::assertSame(GraphUpdates::Live, $site->updates());
    self::assertSame('site', $this->config('graph.settings')->get('default-graph'));
  }

  /**
   * Tests that the radio of each graph chooses the default graph.
   *
   * The radio of the chosen graph is selected. Choosing a radio saves the choice.
   */
  public function testDefaultGraph(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    Graph::create(['id' => 'menus', 'label' => 'Menus', 'connection' => 'sqlite'])->save();
    $this->config('graph.settings')->set('default-graph', 'site')->save();

    $table = $this->container->get('form_builder')->getForm($this->list())['default-graph'];
    self::assertSame('site', $table['#default_value']);
    self::assertSame('Graph', (string) $table['#header'][0]['data']);
    self::assertSame(2, $table['#header'][0]['colspan']);
    self::assertContains('graph-default', $table['menus']['select']['#wrapper_attributes']['class']);
    $label = (string) $this->container->get('renderer')->renderInIsolation($table['menus']['name']);
    self::assertSame('<label for="' . $table['menus']['select']['#id'] . '">Menus</label>', \trim($label));

    $state = (new FormState())->setValues(['default-graph' => 'menus']);
    $this->container->get('form_builder')->submitForm($this->list(), $state);
    self::assertSame([], $state->getErrors());
    self::assertSame('menus', $this->config('graph.settings')->get('default-graph'));
    self::assertSame(['The default graph is now <em class="placeholder">Menus</em>.'], \array_map('strval', $this->container->get('messenger')->messagesByType('status')));
  }

  /**
   * Tests that any source is saved, by name, once each, as the sources are not a fixed list.
   */
  public function testConfig(): void {
    $graph = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'neo4j', 'updates' => 'live']);
    $graph->setSources(['filesystem', 'drupal-entities', 'demo', 'filesystem'])->save();

    $config = $this->config('graph.graph.site');
    self::assertSame('neo4j', $config->get('connection'));
    self::assertNull($config->get('namespace'));
    self::assertSame(['filesystem', 'drupal-entities', 'demo'], $config->get('sources'));
    self::assertSame(GraphUpdates::Live, Graph::load('site')?->updates());
    // Saved with the features enabled by default.
    self::assertSame(Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), $config->get('listeners'));
  }

  /**
   * Tests that every source the site has is offered, by label.
   *
   * The module sources come first, then the other sources sorted by name.
   */
  public function testSources(): void {
    $sources = $this->container->get(GraphSources::class)->all();

    self::assertSame(['filesystem', 'drupal-entities', 'drupal-menus', 'drupal-blocks'], \array_slice(\array_keys($sources), 0, 4));
    self::assertArrayHasKey('demo', $sources);
    self::assertArrayNotHasKey('drupal', $sources);
    self::assertSame('Content entities', $sources['drupal-entities']->label());
  }

  /**
   * Tests that the form rejects a live graph without content, and a graph stored where another graph is stored.
   */
  public function testFormInvalid(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'neo4j'])->save();

    self::assertSame(
      ['updates' => 'A graph also kept up to date as content is saved must have Content among its sources.'],
      $this->submit(['label' => 'Menus', 'id' => 'menus', 'connection' => 'sqlite', 'sources' => ['drupal-menus' => 'drupal-menus'], 'updates' => 'live']),
    );
    self::assertSame(
      ['namespace][neo4j' => '<em class="placeholder">Site</em> is already stored there.'],
      $this->submit(['label' => 'Again', 'id' => 'again', 'connection' => 'neo4j', 'sources' => ['drupal-menus' => 'drupal-menus'], 'updates' => 'seed']),
    );
    self::assertSame([], $this->submit(['label' => 'Menus', 'id' => 'menus', 'connection' => 'sqlite', 'sources' => ['drupal-menus' => 'drupal-menus'], 'updates' => 'seed']));
    self::assertSame(['drupal-menus'], $this->config('graph.graph.menus')->get('sources'));
  }

  /**
   * Tests that the form offers the namespaces the site defines for the connection.
   *
   * The namespaces are defined in graph.namespaces or on the Connections page. A namespace that is no longer defined is
   * rejected, not dropped.
   */
  public function testFormNamespaces(): void {
    $this->config('graph.settings')->set('namespaces', [['connection' => 'sqlite', 'namespace' => 'preview']])->save();
    $values = ['label' => 'Menus', 'id' => 'menus', 'connection' => 'sqlite', 'sources' => ['drupal-menus' => 'drupal-menus'], 'updates' => 'seed'];

    $form = $this->container->get('form_builder')->getForm($this->form(Graph::create()));
    // Default, for the default namespace of the connection, then the defined namespaces.
    self::assertSame(['', 'preview'], \array_keys($form['stored']['namespace']['sqlite']['#options']));
    self::assertSame([''], \array_keys($form['stored']['namespace']['neo4j']['#options']));
    self::assertSame(['visible' => [':input[name="connection"]' => ['value' => 'sqlite']]], $form['stored']['namespace']['sqlite']['#states']);

    // A namespace of another connection is not valid for the chosen connection.
    self::assertSame(['namespace][neo4j' => 'The submitted value <em class="placeholder">preview</em> in the <em class="placeholder">Namespace</em> element is not allowed.'], $this->submit($values + ['namespace' => ['neo4j' => 'preview']]));
    self::assertSame([], $this->submit($values + ['namespace' => ['sqlite' => 'preview', 'neo4j' => '']]));
    self::assertSame('preview', Graph::load('menus')?->namespace());

    $this->config('graph.settings')->set('namespaces', [])->save();
    self::assertSame(
      ['namespace][sqlite' => '<em class="placeholder">preview</em> is not a namespace the site defines for <em class="placeholder">sqlite</em>.'],
      $this->submit($values + ['namespace' => ['sqlite' => 'preview']], Graph::load('menus')),
    );
  }

  /**
   * The rows of the Graphs page.
   */
  public function testRows(): void {
    $graph = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'neo4j', 'namespace' => 'preview', 'updates' => 'live']);
    $graph->setSources(['drupal-entities', 'drupal-blocks', 'demo'])->save();
    $gone = Graph::create(['id' => 'gone', 'label' => 'Gone', 'connection' => 'removed']);
    $gone->setSources(['removed-source'])->save();

    $list = $this->list();
    self::assertSame(['label', 'stored', 'sources', 'updates', 'operations'], \array_keys($list->buildHeader()));

    // Each cell as the page shows it, escaped once, as a connection named with an apostrophe shows.
    $drupal = Graph::create(['id' => 'drupal', 'label' => 'Drupal', 'connection' => 'drupal']);
    $drupal->setSources(['drupal-entities'])->save();
    $quoted = Graph::create(['id' => 'quoted', 'label' => 'Quoted', 'connection' => "o'brien"]);
    $quoted->setSources(["o'source"])->save();
    $render = $list->render();
    $html = (string) $this->container->get('renderer')->renderInIsolation($render);
    $cells = static function (string $id) use ($html): array {
      \preg_match('#<label for="[^"]+">' . \preg_quote($id, '#') . '</label>\s*</td>(.*?)</tr>#s', $html, $row);
      \preg_match_all('#<td[^>]*>(.*?)</td>#s', $row[1] ?? '', $cells);
      return \array_slice(\array_map('trim', $cells[1]), 0, 3);
    };
    self::assertSame(['neo4j (Neo4j), namespace preview', 'Content entities, Block layout, Demo data', 'When seeded, and as content is saved'], $cells('Site'));
    self::assertSame(['removed (not in settings.php)', 'removed-source (not available)', 'Only when seeded'], $cells('Gone'));
    self::assertSame('drupal (Drupal database)', \array_first($cells('Drupal')));
    self::assertSame(['o&#039;brien (not in settings.php)', 'o&#039;source (not available)'], \array_slice($cells('Quoted'), 0, 2));
  }

  private function list(): GraphListBuilder {
    $list = $this->container->get('entity_type.manager')->getListBuilder('graph');
    \assert($list instanceof GraphListBuilder);
    return $list;
  }

  /**
   * Submits the graph form with the given form values.
   *
   * $graph is the graph to edit. NULL to add a graph.
   *
   * @phpstan-param array<string, mixed> $values
   *
   * @return array<string, string>
   *   The form errors, keyed by element.
   */
  private function submit(array $values, ?Graph $graph = NULL): array {
    $form = $this->form($graph ?? Graph::create());
    $state = (new FormState())->setValues($values + ['op' => 'Save']);
    $this->container->get('form_builder')->submitForm($form, $state);

    return \array_map('strval', $state->getErrors());
  }

  private function form(Graph $graph): GraphForm {
    $form = $this->container->get('entity_type.manager')->getFormObject('graph', $graph->isNew() ? 'add' : 'edit')->setEntity($graph);
    \assert($form instanceof GraphForm);
    return $form;
  }

}

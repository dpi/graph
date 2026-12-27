<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm\FewestHops\FewestHops;
use Dpi\Graph\Algorithm\FewestHops\FewestHopsQuery;
use Dpi\Graph\Algorithm\Reachable\Reachable;
use Dpi\Graph\Algorithm\Reachable\ReachableQuery;
use Dpi\Graph\Bridge\Drupal\Command\DrupalGraphLoadCommand;
use Dpi\Graph\Bridge\Drupal\Props\ConfigEntityNodeProps;
use Dpi\Graph\Bridge\Drupal\Props\DrupalPropsFactory;
use Dpi\Graph\Bridge\Drupal\Props\EntityNodeProps;
use Dpi\Graph\Bridge\Drupal\Props\FrontNodeProps;
use Dpi\Graph\Bridge\Drupal\Props\UrlNodeProps;
use Dpi\Graph\Bridge\Drupal\Source\BlockGraphSource;
use Dpi\Graph\Bridge\Drupal\Source\DrupalFileSystemSource;
use Dpi\Graph\Bridge\Drupal\Source\Edge\ReferenceEdgeProps;
use Dpi\Graph\Bridge\Drupal\Source\Edge\Relation;
use Dpi\Graph\Bridge\Drupal\Source\EntityGraphSource;
use Dpi\Graph\Bridge\Drupal\Source\MenuGraphSource;
use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Node\NodeInterface;
use Dpi\Graph\Props\NodeProps;
use Dpi\Graph\Source\AsGraphSource;
use Dpi\Graph\Source\FileSystem\FileNodeInterface;
use Dpi\Graph\Source\FileSystem\FileNodeProps;
use Dpi\Graph\Source\FileSystem\FileSystems;
use Dpi\Graph\Source\FileSystem\FileSystemSource;
use Dpi\Graph\Source\FileSystem\LocalFileNode;
use Dpi\Graph\Source\GraphSourceLoader;
use Dpi\Graph\Sync\Origins;
use Dpi\Graph\Traversal\Direction;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\filter\Entity\FilterFormat;
use Drupal\graph\Command\GraphSeedCommand;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\Event\GraphSeededEvent;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaTypeInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphEntityCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use function Safe\file_put_contents;
use function Safe\mkdir;

/**
 * Tests the site sources, each loaded separately into one graph.
 *
 * The sources are the entities and the files on disk. Each file entity is joined to the file.
 *
 * A page of nested paragraphs ends in a document with a file on disk: page › accordion › accordion item › media
 * › file entity › the file. The test runs once with the file in public://, and once in private://. The site
 * directory of a Kernel test is in vfsStream, and so is the private directory, next to the public directory.
 */
#[CoversClass(DrupalFileSystemSource::class)]
#[CoversClass(FileSystemSource::class)]
#[CoversClass(GraphSourceLoader::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class SiteGraphTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use EntityReferenceFieldCreationTrait;
  use GraphEntityCreationTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use UserCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'entity_reference_revisions',
    'paragraphs',
    'pinto',
    'graph',
  ];

  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    mkdir($this->siteDirectory . '/private', 0775);
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
  }

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    $this->createMediaType('file', ['id' => 'document']);
    $private = $this->createMediaType('file', ['id' => 'private_document']);
    $storage = FieldStorageConfig::loadByName('media', $this->sourceField($private));
    self::assertInstanceOf(FieldStorageConfig::class, $storage);
    $storage->setSetting('uri_scheme', 'private')->save();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    ParagraphsType::create(['id' => 'accordion', 'label' => 'Accordion'])->save();
    ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
    $this->createParagraphsField('node', 'page', 'field_content');
    $this->createParagraphsField('paragraph', 'accordion', 'field_items');
    $this->createEntityReferenceField('paragraph', 'accordion_item', 'field_document', 'Document', 'media');
  }

  /**
   * Tests that the public and private directories of the site are each a file system.
   */
  public function testFileSystems(): void {
    $fileSystems = $this->fileSystems();

    self::assertTrue($fileSystems->has('public'));
    self::assertTrue($fileSystems->has('private'));
    self::assertFalse($fileSystems->has('temporary'), 'Not visible');
  }

  /**
   * Tests that the seed command loads every file with `--source=filesystem`.
   */
  public function testSeedFiles(): void {
    $this->createPage('document', 'public://2026/10/brochure.pdf', 'brochure');
    $this->createPage('private_document', 'private://contracts/signed.pdf', 'signed');
    $namespace = 'files_' . $this->databasePrefix;
    $store = $this->store('drupal', $namespace);

    $tester = new CommandTester($this->container->get(DrupalGraphLoadCommand::class));
    self::assertSame(0, $tester->execute([
      'connection' => 'drupal',
      '--namespace' => $namespace,
      '--source' => AsGraphSource::nameOf(DrupalFileSystemSource::class),
    ], ['decorated' => FALSE]), $tester->getDisplay());

    $fileSystems = $this->fileSystems();
    self::assertSame(
      self::everything($store)['files'],
      [
        (string) $fileSystems->node('private://contracts/signed.pdf')?->id(),
        (string) $fileSystems->node('public://2026/10/brochure.pdf')?->id(),
      ],
    );
  }

  /**
   * Tests that the load command merges each source into the existing graph.
   *
   * The files on disk load first, then the file entities. The file of a file entity is the same node, with the origins
   * of both.
   */
  public function testLoadMerges(): void {
    [, , , $media] = $this->createPage('document', 'public://2026/10/brochure.pdf', 'brochure');
    $file = self::nodeId($this->fileOf($media));
    $brochure = $this->fileSystems()->node('public://2026/10/brochure.pdf')?->id();
    self::assertNotNull($brochure);
    $namespace = 'merge_' . $this->databasePrefix;
    $store = $this->store('drupal', $namespace);

    $tester = new CommandTester($this->container->get(DrupalGraphLoadCommand::class));
    self::assertSame(0, $tester->execute([
      'connection' => 'drupal',
      '--namespace' => $namespace,
      '--source' => AsGraphSource::nameOf(DrupalFileSystemSource::class),
    ], ['decorated' => FALSE]), $tester->getDisplay());
    $everything = self::everything($store);
    self::assertSame([$brochure->value], $everything['files']);
    self::assertSame([], \array_filter(\array_keys($everything['nodes']), static fn (string $id): bool => \str_starts_with($id, 'drupal:entity:')), 'No entities');
    self::assertFalse($everything['nodes'][$brochure->value][DrupalFileSystemSource::ORPHANED], 'A file entity has the file, loaded or not');

    self::assertSame(0, $tester->execute([
      'connection' => 'drupal',
      '--namespace' => $namespace,
      '--source' => AsGraphSource::nameOf(EntityGraphSource::class),
      '--entity-type' => ['file'],
    ], ['decorated' => FALSE]), $tester->getDisplay());
    self::assertSame(NodeId::list([$file, $brochure]), $this->pathIn($store, $file, $brochure));
    $props = $store->loadNode($brochure)?->props;
    self::assertNotNull($props);
    self::assertTrue($props->get(FileNodeInterface::PRESENT), 'What the files on disk gave is kept');
    self::assertSame(Origins::sorted([$brochure, $file]), Origins::sorted(Origins::of($props) ?? []), 'Each source an origin');
  }

  /**
   * Tests that the store reads back typed props.
   *
   * The site props factory (DrupalPropsFactory) types the props read back from the site graph. Each node class has a
   * props class: EntityNodeProps for an entity node, FileNodeProps for a file, and so on. Every edge has
   * ReferenceEdgeProps, however the store reads the node or edge.
   */
  public function testTypedProps(): void {
    $this->createPage('document', 'public://2026/10/brochure.pdf', 'brochure');
    $namespace = 'props_' . $this->databasePrefix;
    // The graph of the namespace reads the main navigation and the footer, so the graph has the menu nodes.
    Graph::create(['id' => 'props', 'label' => 'Props', 'connection' => 'drupal', 'namespace' => $namespace])->save();
    $this->config('graph.settings')->set('source-settings.drupal-menus.menus', ['main', 'footer'])->save();
    $this->container->get('kernel')->rebuildContainer();
    $store = $this->store('drupal', $namespace);
    $tester = new CommandTester($this->container->get(DrupalGraphLoadCommand::class));
    self::assertSame(0, $tester->execute(['connection' => 'drupal', '--namespace' => $namespace], ['decorated' => FALSE]), $tester->getDisplay());

    $factory = new DrupalPropsFactory();
    $expected = static fn (NodeInterface $node): string => $factory->createNodeProps($node, NodeProps::of())::class;
    $seen = [];
    foreach ($store->nodes() as $node => $props) {
      self::assertSame($expected($node), $props::class, $node->id()->value);
      self::assertSame($expected($node), $store->loadNode($node->id())?->props::class, 'loadNode() ' . $node->id()->value);
      foreach ($store->algorithm(Reachable::class)->find(new ReachableQuery(
        from: $node->id(),
        maxHops: 1,
      )) as $reached => $reachedProps) {
        self::assertSame($expected($reached), $reachedProps::class, 'reachable() ' . $reached->id()->value);
      }
      $seen[$expected($node)] = TRUE;
    }
    self::assertEqualsCanonicalizing([EntityNodeProps::class, ConfigEntityNodeProps::class, UrlNodeProps::class, FrontNodeProps::class, FileNodeProps::class], \array_keys($seen), 'Each kind of node is in the graph');

    $edges = 0;
    foreach ($store->edges() as $edge => $props) {
      self::assertSame(ReferenceEdgeProps::class, $props::class, (string) $edge);
      foreach ($store->algorithm(FewestHops::class)->find(new FewestHopsQuery(
        from: $edge->from->id(),
        to: $edge->to->id(),
      ))->edges ?? [] as $step) {
        self::assertSame(ReferenceEdgeProps::class, $step->props::class, 'fewestHops() ' . $step->id);
      }
      $edges++;
    }
    self::assertGreaterThan(0, $edges);
  }

  /**
   * Tests that the seed command loads each configured graph with the graph sources, or only the named graph.
   *
   * The sources load one at a time, each adding to the previous sources.
   */
  public function testSeedGraphs(): void {
    [$page] = $this->createPage('document', 'public://2026/10/brochure.pdf', 'brochure');
    $content = Graph::create(['id' => 'content', 'label' => 'Content', 'connection' => 'drupal', 'namespace' => 'content_' . $this->databasePrefix]);
    $content->setSources(['drupal-entities'])->save();
    $mixed = Graph::create(['id' => 'mixed', 'label' => 'Mixed', 'connection' => 'drupal', 'namespace' => 'mixed_' . $this->databasePrefix]);
    $mixed->setSources(['demo', 'filesystem'])->save();
    $contentStore = $this->store('drupal', 'content_' . $this->databasePrefix);
    $mixedStore = $this->store('drupal', 'mixed_' . $this->databasePrefix);

    try {
      // The seeds, as the event of each seed says: the graph id, whether the graph was emptied, and whether the seed
      // succeeded.
      $seeds = [];
      $this->container->get('event_dispatcher')->addListener(GraphSeededEvent::class, static function (GraphSeededEvent $event) use (&$seeds): void {
        $seeds[] = [$event->graph->id(), $event->reset, $event->succeeded];
      });
      $command = $this->container->get(GraphSeedCommand::class);
      self::assertInstanceOf(GraphSeedCommand::class, $command);
      $tester = new CommandTester($command);
      self::assertSame(0, $tester->execute(['graph' => 'content'], ['decorated' => FALSE]), $tester->getDisplay());
      self::assertSame([['content', TRUE, TRUE]], $seeds);
      self::assertMatchesRegularExpression('/^ +content +drupal-entities +\d+ +\d+ .+ ok +$/m', $tester->getDisplay(), 'A row per source, by graph');
      self::assertSame('Downloads', $contentStore->loadNode(self::nodeId($page))?->props->get('label'));
      $files = self::everything($contentStore);
      self::assertSame([(string) $this->fileSystems()->node('public://2026/10/brochure.pdf')?->id()], $files['files'], 'Only the file entity\'s file');
      self::assertArrayNotHasKey(DrupalFileSystemSource::ORPHANED, $files['nodes'][$files['files'][0]], 'Not the files on disk');

      self::assertSame(0, $tester->execute([], ['decorated' => FALSE]), $tester->getDisplay());
      self::assertMatchesRegularExpression("/^ +mixed +mixed_{$this->databasePrefix} +demo .+ ok +\n +filesystem .+ ok +$/m", $tester->getDisplay(), 'With the namespace of each graph, the graphs\' differing');
      self::assertSame([(string) $this->fileSystems()->node('public://2026/10/brochure.pdf')?->id()], self::everything($mixedStore)['files']);
      self::assertSame('London', $mixedStore->loadNode(NodeId::of('LON'))?->props->get('name'), 'The demo data, added to the files');
      self::assertNull($mixedStore->loadNode(self::nodeId($page)));

      // A deleted page stays in a graph seeded with --no-reset, and is removed from a graph emptied first, which is the
      // seed default.
      $page->delete();
      self::assertSame(0, $tester->execute(['graph' => 'content', '--no-reset' => TRUE], ['decorated' => FALSE]), $tester->getDisplay());
      self::assertNotNull($contentStore->loadNode(self::nodeId($page)), 'Merged into what the graph has');
      self::assertSame(['content', FALSE, TRUE], \array_last($seeds));
      self::assertSame(0, $tester->execute(['graph' => 'content'], ['decorated' => FALSE]), $tester->getDisplay());
      self::assertNull($contentStore->loadNode(self::nodeId($page)), 'Emptied first');

      self::assertSame(Command::INVALID, $tester->execute(['graph' => 'nope'], ['decorated' => FALSE]));
    }
    finally {
      $contentStore->drop();
    }
  }

  /**
   * Tests that the page leads to a file on disk, public or private: six nodes.
   */
  public function testFileOnDisk(): void {
    $this->assertPageLeadsToItsFile('document', 'public://2026/10/brochure.pdf');
    $this->assertPageLeadsToItsFile('private_document', 'private://contracts/signed.pdf');
  }

  /**
   * Tests that a file entity with no file on disk has no file node.
   */
  public function testFileMissing(): void {
    [, , , $media] = $this->createPage('document', 'public://missing.pdf', NULL);
    $file = $this->fileOf($media);

    $this->build();

    $id = $this->fileSystems()->node('public://missing.pdf')?->id();
    self::assertNotNull($id, 'It would have a node');
    self::assertNull($this->graph->algorithm(FewestHops::class)->find(new FewestHopsQuery(
      from: $id,
      to: $id,
      maxHops: 0,
    )), 'But it has none');
    self::assertSame(NodeId::list([self::nodeId($media), self::nodeId($file)]), $this->path(self::nodeId($media), self::nodeId($file)));
  }

  /**
   * Tests the sources separately and together.
   *
   * The entities come with the file of each file entity, as the file system finds the file. The files on disk have no
   * edges, and are each `orphaned` or not. Loaded in the other order, the graph is the same, origins included, as the
   * file node merges with the origins of both.
   */
  public function testSourceOrder(): void {
    [$page, , , $media] = $this->createPage('private_document', 'private://contracts/signed.pdf', 'signed');
    file_put_contents('public://unused.txt', 'nobody links to me');
    $fileSystems = $this->fileSystems();
    $signed = (string) $fileSystems->node('private://contracts/signed.pdf')?->id();
    $unused = (string) $fileSystems->node('public://unused.txt')?->id();
    $file = self::nodeId($this->fileOf($media));

    $files = $this->container->get(DrupalFileSystemSource::class);
    $uris = [];
    foreach ($files->nodes() as $node => $props) {
      self::assertInstanceOf(LocalFileNode::class, $node);
      $uris[] = $props['uri'];
    }
    \sort($uris);
    self::assertSame(['private://contracts/signed.pdf', 'public://unused.txt'], $uris);

    $types = ['file', 'media', 'node', 'paragraph'];
    $entitySource = $this->build($types);
    $entities = $this->newGraph();
    GraphSourceLoader::load($entitySource, $entities);
    self::assertSame([$signed], self::everything($entities)['files'], 'The file entity\'s file');
    self::assertTrue(self::everything($entities)['nodes'][$signed][FileNodeInterface::PRESENT], 'Looked up');
    $filesOnly = $this->newGraph();
    GraphSourceLoader::load($files, $filesOnly);
    self::assertSame([], self::everything($filesOnly)['edges']);
    self::assertFalse(self::everything($filesOnly)['nodes'][$signed][DrupalFileSystemSource::ORPHANED]);
    self::assertTrue(self::everything($filesOnly)['nodes'][$unused][DrupalFileSystemSource::ORPHANED]);

    // The site, then the same sources in the other order, into another graph.
    $other = $this->newGraph();
    foreach ([BlockGraphSource::class, MenuGraphSource::class, EntityGraphSource::class, DrupalFileSystemSource::class] as $source) {
      GraphSourceLoader::load(match ($source) {
        EntityGraphSource::class => $entitySource,
        MenuGraphSource::class => $this->menuSource(),
        default => $this->container->get($source),
      }, $other);
    }

    self::assertSame(self::everything($this->graph, TRUE), self::everything($other, TRUE));
    self::assertCount(2, self::everything($other)['files'], 'One node per file');
    self::assertSame(Origins::sorted([$file, NodeId::of($signed)]), self::everything($this->graph, TRUE)['nodes'][$signed][Origins::PROP]);
    // The main navigation and the footer come from the menu source.
    $menus = [];
    foreach ($this->menuSource()->nodes() as $node => $props) {
      $menus[] = $node->id()->value;
    }
    self::assertSame(
      \array_diff_key(self::everything($this->graph)['nodes'], \array_flip([...self::everything($this->graph)['files'], ...$menus])),
      \array_diff_key(self::everything($entities)['nodes'], \array_flip(self::everything($entities)['files'])),
      'The same entities as the entity source',
    );
    self::assertSame(
      NodeId::list([self::nodeId($media), $file, $signed]),
      $this->path(self::nodeId($media), NodeId::of($signed)),
    );
    self::assertNull($this->path(self::nodeId($page), NodeId::of($unused)), 'Nothing uses it');
  }

  /**
   * Tests that files without file entities are orphaned.
   *
   * Every file on disk is a node. A file without a file entity is orphaned, with nothing leading to the file. The other
   * files are not orphaned, whether or not the file entities are loaded.
   */
  public function testOrphaned(): void {
    [, , , $media] = $this->createPage('private_document', 'private://contracts/signed.pdf', 'signed');
    $file = self::nodeId($this->fileOf($media));
    file_put_contents('public://unused.txt', 'nobody links to me');
    mkdir('private://stray');
    file_put_contents('private://stray/old.pdf', 'old');
    $fileSystems = $this->fileSystems();
    $orphans = ['public://unused.txt' => TRUE, 'private://stray/old.pdf' => TRUE, 'private://contracts/signed.pdf' => FALSE];

    $this->build(['media', 'node', 'paragraph']);
    $files = self::everything($this->graph)['nodes'];
    foreach ($orphans as $uri => $orphaned) {
      $id = (string) $fileSystems->node($uri)?->id();
      self::assertSame($orphaned, $files[$id][DrupalFileSystemSource::ORPHANED] ?? NULL, $uri);
      self::assertSame([], $this->graph->algorithm(Reachable::class)->find(new ReachableQuery(
        from: NodeId::of($id),
        maxHops: 1,
        filter: NULL,
        direction: Direction::In,
      ))->ids(), 'No file entity loaded: ' . $uri);
    }

    $this->graph = $this->newGraph();
    $this->build(['file', 'media', 'node', 'paragraph']);

    $files = self::everything($this->graph)['nodes'];
    foreach ($orphans as $uri => $orphaned) {
      $id = (string) $fileSystems->node($uri)?->id();
      self::assertSame($uri, $files[$id]['uri'] ?? NULL, $uri);
      self::assertSame($orphaned, $files[$id][DrupalFileSystemSource::ORPHANED] ?? NULL, $uri);
      self::assertSame($orphaned ? [] : [$file], $this->graph->algorithm(Reachable::class)->find(new ReachableQuery(
        from: NodeId::of($id),
        maxHops: 1,
        filter: NULL,
        direction: Direction::In,
      ))->ids(), $uri);
    }
  }

  /**
   * Tests that files generated by Drupal are skipped, in either scheme.
   *
   * Generated files are not listed, not orphaned, and not joined to a file entity. The same applies to code and front
   * end assets, wherever they are.
   */
  public function testGeneratedFiles(): void {
    [, , , $media] = $this->createPage('document', 'public://styles/thumbnail/public/hero.jpg', 'a derivative');
    $generated = [
      'public://.htaccess',
      'public://css/css_abc.css',
      'public://js/js_abc.js',
      'public://media-icons/generic/generic.png',
      // The config export directory of a Kernel test is in the public files.
      'public://config/sync/system.site.yml',
      'public://php/twig/abc/template.php',
      'public://translations/drupal.fr.po',
      'private://.htaccess',
      'private://styles/thumbnail/private/secret.jpg',
      'public://2026/10/shell.php',
      'public://2026/10/page.html.twig',
      'public://2026/10/theme.min.js',
      'private://2026/10/override.css.gz',
    ];
    foreach ($generated as $uri) {
      $directory = \dirname($uri);
      $this->container->get('file_system')->prepareDirectory($directory, 1);
      file_put_contents($uri, 'generated');
    }
    file_put_contents('public://stylesheet.pdf', 'content');

    $this->build(['file', 'media', 'node', 'paragraph']);

    $uris = [];
    foreach ($this->container->get(DrupalFileSystemSource::class)->nodes() as $props) {
      $uris[] = $props['uri'];
    }
    self::assertSame(['public://stylesheet.pdf'], $uris);
    $everything = self::everything($this->graph);
    self::assertSame([(string) $this->fileSystems()->node('public://stylesheet.pdf')?->id()], $everything['files']);
    self::assertNull($this->path(self::nodeId($media), NodeId::of((string) $this->fileSystems()->node('public://styles/thumbnail/public/hero.jpg')?->id())));
  }

  /**
   * Tests that a file links to the file when the user can download the file.
   *
   * A public file always links. A private file links through the file entity. An orphaned private file never links.
   */
  public function testFileLinks(): void {
    $this->createPage('document', 'public://2026/10/brochure.pdf', 'brochure');
    $this->createPage('private_document', 'private://contracts/signed.pdf', 'signed');
    file_put_contents('public://unused.txt', 'nobody links to me');
    file_put_contents('private://stray.pdf', 'stray');
    // The first user is uid 1, which bypasses access.
    $this->createUser();
    $this->setUpCurrentUser([], ['access content', 'view media']);

    $entities = $this->container->get(GraphEntities::class);
    $url = function (string $uri) use ($entities): ?string {
      $node = $this->fileSystems()->node($uri);
      self::assertInstanceOf(LocalFileNode::class, $node);

      return $entities->fileUrl($node)?->toString();
    };
    $generator = $this->container->get('file_url_generator');

    self::assertSame($generator->generate('public://2026/10/brochure.pdf')->toString(), $url('public://2026/10/brochure.pdf'));
    self::assertSame($generator->generate('public://unused.txt')->toString(), $url('public://unused.txt'), 'Public, with no file entity');
    self::assertSame($generator->generate('private://contracts/signed.pdf')->toString(), $url('private://contracts/signed.pdf'), 'Its media can be viewed');
    self::assertNull($url('private://stray.pdf'), 'Orphaned and private');

    $this->setUpCurrentUser([], ['access content']);
    self::assertNull($url('private://contracts/signed.pdf'), 'Its media cannot be viewed');
  }

  /**
   * Tests that the links are the links in the format output.
   *
   * Plain text escapes HTML, so a link written as HTML is text, and no file.
   */
  public function testFormatOutput(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    file_put_contents('public://escaped.pdf', 'escaped');
    $url = $this->container->get('file_url_generator')->generateString('public://escaped.pdf');
    $page = Node::create(['type' => 'page', 'title' => 'Escaped', 'body' => ['value' => '<a href="' . $url . '">Brochure</a>', 'format' => 'plain_text']]);
    $page->save();

    $this->build(['file', 'node']);

    $file = (string) $this->fileSystems()->node('public://escaped.pdf')?->id();
    self::assertArrayNotHasKey(self::nodeId($page) . ' > ' . $file, self::everything($this->graph)['edges']);
  }

  /**
   * Tests that the text of a page links to files on disk.
   *
   * Each linked file is a file node with an edge from the page. The node is `present` when the file is on disk, and
   * without `present` when the file is not. A link elsewhere is no file. The entity source alone has the linked files,
   * with no linked file `present`.
   */
  public function testTextLinks(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    mkdir('public://2026');
    file_put_contents('public://2026/hero.jpg', 'hero');
    file_put_contents('public://teaser.jpg', 'teaser');
    mkdir('private://contracts');
    file_put_contents('private://contracts/signed.pdf', 'signed');
    // The links are read from the format output. This format changes nothing.
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
    $generator = $this->container->get('file_url_generator');
    $page = Node::create([
      'type' => 'page',
      'title' => 'Linked',
      'body' => [
        'value' => \sprintf(
          '<img src="%s" alt=""><a href="%s">Contract</a><a href="%s">Gone</a><a href="https://elsewhere.example/sites/default/files/x.jpg">Elsewhere</a><a href="/node/1">A page</a><img src="%s" alt="">',
          $generator->generateString('public://2026/hero.jpg'),
          $generator->generateAbsoluteString('private://contracts/signed.pdf'),
          $generator->generateString('public://gone.pdf'),
          $generator->generateString('public://teaser.jpg'),
        ),
        'format' => 'full_html',
      ],
    ]);
    $page->save();
    $fileSystems = $this->fileSystems();
    $id = static fn (string $uri): string => (string) $fileSystems->node($uri)?->id();
    $linked = ['private://contracts/signed.pdf', 'public://2026/hero.jpg', 'public://gone.pdf', 'public://teaser.jpg'];

    $this->build(['file', 'node']);

    $everything = self::everything($this->graph);
    $ids = \array_map($id, $linked);
    \sort($ids);
    self::assertSame($ids, $everything['files'], 'Nothing from elsewhere');
    foreach ($linked as $uri) {
      $edge = $everything['edges'][self::nodeId($page) . ' > ' . $id($uri)] ?? NULL;
      self::assertSame(['current' => TRUE, 'field' => 'body', 'langcode' => '*', 'references' => ['link:body:*:current'], 'relation' => 'link'], $edge, $uri);
      $props = $everything['nodes'][$id($uri)];
      self::assertSame($uri, $props['uri'], $uri);
      self::assertSame(LocalFileNode::FILE_SYSTEM, $props['fileSystem'], $uri);
      if ($uri === 'public://gone.pdf') {
        self::assertArrayNotHasKey(FileNodeInterface::PRESENT, $props, 'Not on disk');
        self::assertArrayNotHasKey('size', $props);
        self::assertArrayNotHasKey(DrupalFileSystemSource::ORPHANED, $props, 'Only a file on disk can be');
      }
      else {
        self::assertTrue($props[FileNodeInterface::PRESENT], $uri);
        self::assertTrue($props[DrupalFileSystemSource::ORPHANED], 'No file entity has it');
      }
    }
    self::assertSame(NodeId::list([self::nodeId($page), $id('private://contracts/signed.pdf')]), $this->path(self::nodeId($page), NodeId::of($id('private://contracts/signed.pdf'))));

    $entities = $this->newGraph();
    GraphSourceLoader::load($this->container->get(EntityGraphSource::class)->withEntityTypes(['node']), $entities);
    $alone = self::everything($entities);
    self::assertSame($ids, $alone['files']);
    foreach ($alone['files'] as $file) {
      self::assertArrayNotHasKey(FileNodeInterface::PRESENT, $alone['nodes'][$file], 'Nothing looked');
    }
  }

  /**
   * Tests that the nodes the page reaches, read back with the site node factory, end in the file node, with the uri.
   */
  public function testReachedFiles(): void {
    [$page] = $this->createPage('document', 'public://2026/10/brochure.pdf', 'brochure');

    $this->build();

    $id = (string) $this->fileSystems()->node('public://2026/10/brochure.pdf')?->id();
    $reached = $this->graph->algorithm(Reachable::class)->find(new ReachableQuery(
      from: self::nodeId($page),
      maxHops: 10,
    ));
    $node = $reached->node(NodeId::of($id));
    self::assertInstanceOf(LocalFileNode::class, $node);
    self::assertSame('public://2026/10/brochure.pdf', (string) $node->uri());
    self::assertSame(5, $reached->hops(NodeId::of($id)));
  }

  /**
   * Builds the graph, and checks that the page leads to the file on disk, and what the file node says about the file.
   */
  private function assertPageLeadsToItsFile(string $mediaType, string $uri): void {
    [$page, $accordion, $item, $media] = $this->createPage($mediaType, $uri, 'contents');
    $file = $this->fileOf($media);

    $this->build();

    $node = $this->fileSystems()->node($uri);
    self::assertInstanceOf(LocalFileNode::class, $node);
    $onDisk = $node->id();
    self::assertSame(
      NodeId::list([
        self::nodeId($page),
        self::nodeId($accordion),
        self::nodeId($item),
        self::nodeId($media),
        self::nodeId($file),
        $onDisk,
      ]),
      $this->path(self::nodeId($page), $onDisk),
    );

    [$scheme, $path] = \explode('://', $uri, 2);
    self::assertStringStartsWith("file:local:{$scheme}:", $onDisk->value);
    self::assertStringNotContainsString(\basename($path), $onDisk->value, 'The id hides the path');
    $props = $this->graph->algorithm(FewestHops::class)->find(new FewestHopsQuery(
      from: $onDisk,
      to: $onDisk,
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [];
    self::assertSame(LocalFileNode::FILE_SYSTEM, $props['fileSystem'] ?? NULL);
    self::assertSame($scheme, $props['scheme'] ?? NULL);
    self::assertSame($path, $props['path'] ?? NULL);
    self::assertSame($uri, $props['uri'] ?? NULL);
    self::assertSame(\strlen('contents'), $props['size'] ?? NULL);

    $edge = $this->graph->algorithm(FewestHops::class)->find(new FewestHopsQuery(
      from: self::nodeId($file),
      to: $onDisk,
      maxHops: 1,
    ))?->edges[0]->props->toArray() ?? [];
    self::assertSame(Relation::FILE, $edge['relation'] ?? NULL);
    self::assertSame(EntityGraphSource::FILE_URI_FIELD, $edge['field'] ?? NULL);
    self::assertTrue($edge['current'] ?? NULL);
    self::assertArrayNotHasKey('future', $edge);
  }

  /**
   * Creates a page with an accordion, an accordion item, and a document.
   *
   * @param string $mediaType
   *   The media type of the document.
   * @param string $uri
   *   The uri of the document file.
   * @param string|null $contents
   *   The contents to write to the file. NULL to keep the file off the disk.
   *
   * @return array{0: \Drupal\node\Entity\Node, 1: \Drupal\paragraphs\Entity\Paragraph, 2: \Drupal\paragraphs\Entity\Paragraph, 3: \Drupal\media\Entity\Media}
   *   The page, the accordion, the item and the document.
   */
  private function createPage(string $mediaType, string $uri, ?string $contents): array {
    if ($contents !== NULL) {
      $directory = \dirname($uri);
      $this->container->get('file_system')->prepareDirectory($directory, 1);
      file_put_contents($uri, $contents);
    }
    $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
    $file->setPermanent();
    $file->save();
    $media = Media::create([
      'bundle' => $mediaType,
      'name' => \basename($uri),
      $this->sourceField($this->mediaType($mediaType)) => ['target_id' => $file->id()],
    ]);
    $media->save();

    $item = Paragraph::create(['type' => 'accordion_item', 'field_document' => $media]);
    $accordion = Paragraph::create(['type' => 'accordion', 'field_items' => [$item]]);
    $page = Node::create(['type' => 'page', 'title' => 'Downloads', 'field_content' => [$accordion]]);
    $page->save();

    return [$page, $accordion, $item, $media];
  }

  private function mediaType(string $id): MediaTypeInterface {
    $type = $this->container->get('entity_type.manager')->getStorage('media_type')->load($id);
    self::assertInstanceOf(MediaTypeInterface::class, $type);

    return $type;
  }

  private function sourceField(MediaTypeInterface $type): string {
    return (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();
  }

  private function fileOf(Media $media): ContentEntityInterface {
    $file = $media->get($this->sourceField($this->mediaType($media->bundle())))->entity;
    self::assertInstanceOf(File::class, $file);

    return $file;
  }

  /**
   * Gets the nodes and edges of a graph, in order, and the ids of the files.
   *
   * The `origins` of each node and edge are included when $origins is TRUE.
   *
   * @return array{nodes: array<string, array<string, mixed>>, edges: array<string, array<string, mixed>>, files: list<string>}
   *   The nodes keyed by id, and the edges keyed by "from > to", each with the props.
   */
  private static function everything(AdapterGraphStore $graph, bool $origins = FALSE): array {
    $nodes = $edges = $files = [];
    foreach ($graph->nodes() as $node => $props) {
      $id = $node->id()->value;
      $nodes[$id] = $origins ? $props->toArray() : self::withoutOrigins($props->toArray());
      \ksort($nodes[$id]);
      if ($node instanceof LocalFileNode) {
        $files[] = $id;
      }
    }
    foreach ($graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      \ksort($props);
      $edges["{$from} > {$to}"] = $origins ? $props : self::withoutOrigins($props);
    }
    \ksort($nodes);
    \ksort($edges);
    \sort($files);

    return ['nodes' => $nodes, 'edges' => $edges, 'files' => $files];
  }

  /**
   * Gets the ids on the fewest-hops path in a store, following live edges.
   *
   * @return list<\Dpi\Graph\Id\NodeId>|null
   *   The node ids from $from to $to, or NULL when there is no path.
   */
  private function pathIn(AdapterGraphStore $store, NodeId $from, NodeId $to): ?array {
    return $store->algorithm(FewestHops::class)->find(new FewestHopsQuery(
      from: $from,
      to: $to,
      maxHops: 10,
    ))?->ids();
  }

  private function fileSystems(): FileSystems {
    return $this->container->get(FileSystems::class);
  }

}

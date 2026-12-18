<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\UserSession;
use Drupal\entity_test\Entity\EntityTestExternal;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Settings\Preset;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\redirect\Entity\Redirect;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\preg_grep;
use function Safe\preg_replace;

/**
 * Tests the site URLs.
 *
 * The URLs are the URL of each page at every base URL, the URLs of the aliases and redirects, and the links to those
 * URLs in text. Each is an absolute URL that leads on to the page.
 *
 * The site is at http://localhost/ (the test request), and also at https://example.com/ (graph.settings base-urls).
 */
#[CoversClass(Bridge\Url\SiteUrls::class)]
#[CoversClass(Bridge\Source\EventListener\CanonicalUrlListener::class)]
#[CoversClass(Bridge\Source\EventListener\PathAliasListener::class)]
#[CoversClass(Bridge\Source\EventListener\RedirectListener::class)]
#[CoversClass(Bridge\Source\EventListener\LinkedUrlListener::class)]
#[CoversClass(Bridge\Source\EventListener\LinkedRemoteListener::class)]
#[CoversClass(Bridge\Source\EventListener\LinkFieldListener::class)]
#[CoversClass(Bridge\Source\EventListener\FrontPageListener::class)]
#[CoversClass(Bridge\Source\EventListener\RenderedPageListener::class)]
#[CoversClass(Bridge\Source\EventListener\RenderedViewModesListener::class)]
#[CoversClass(Bridge\Url\LinkUris::class)]
#[CoversClass(Bridge\Url\InboundPaths::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class SiteUrlsGraphTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use GraphStoreTrait;

  private const LOCAL = 'http://localhost/';

  private const EXAMPLE = 'https://example.com/';

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'node',
    'text',
    'filter',
    'link',
    'views',
    'path_alias',
    'language',
    'redirect',
    'pinto',
    'graph',
  ];

  /**
   * The page all the URLs lead to.
   */
  private Node $about;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('redirect');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'file', 'node', 'filter', 'language', 'redirect', 'graph']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();
    $this->config('graph.settings')->set('base-urls', ['https://Example.com', self::LOCAL])->save();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    // The links are read from the format output. This format changes nothing.
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();

    $this->about = Node::create(['type' => 'page', 'title' => 'About']);
    $this->about->save();
    $this->letVisitorsView();
  }

  /**
   * Tests that the registry has the base URL of the site, then the configured base URLs, each once.
   */
  public function testBaseUrls(): void {
    self::assertSame([self::LOCAL, self::EXAMPLE], $this->container->get(Bridge\Url\SiteUrls::class)->bases());
  }

  /**
   * Tests that the settings form has a field for each base URL, and an empty field.
   *
   * Empty fields are dropped, and only absolute http or https URLs are saved.
   */
  public function testSettingsForm(): void {
    $form = $this->container->get('form_builder')->getForm(GraphSettingsForm::class);
    self::assertSame(['https://Example.com', self::LOCAL, ''], [$form['base-urls'][0]['#default_value'], $form['base-urls'][1]['#default_value'], $form['base-urls'][2]['#default_value']]);
    self::assertArrayNotHasKey(3, $form['base-urls']);

    $form_state = (new FormState())->setValues(['base-urls' => ['', 'https://other.example/', 'ftp://example.com/']]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertArrayHasKey('base-urls][2', $form_state->getErrors());

    $form_state = (new FormState())->setValues(['base-urls' => ['', ' https://other.example/ ', '']]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertSame(['https://other.example/'], $this->config('graph.settings')->get('base-urls'));
  }

  /**
   * Tests that the canonical URL of a page is a node on each base URL, with an edge to the page.
   */
  public function testCanonicalUrls(): void {
    $this->build(['node']);

    $id = $this->about->id();
    self::assertSame([
      self::LOCAL . "node/{$id}" => ['base' => self::LOCAL, 'bundle' => self::LOCAL, 'kind' => Bridge\Node\EntityKind::Locator->value, 'type' => Bridge\Node\UrlNode::NODE_TYPE, 'url' => self::LOCAL . "node/{$id}", 'urlType' => Bridge\Url\UrlType::Canonical->value],
      self::EXAMPLE . "node/{$id}" => ['base' => self::EXAMPLE, 'bundle' => self::EXAMPLE, 'kind' => Bridge\Node\EntityKind::Locator->value, 'type' => Bridge\Node\UrlNode::NODE_TYPE, 'url' => self::EXAMPLE . "node/{$id}", 'urlType' => Bridge\Url\UrlType::Canonical->value],
    ], \array_filter($this->urlNodes(), static fn (string $url): bool => \str_ends_with($url, "/node/{$id}"), \ARRAY_FILTER_USE_KEY));
    self::assertSame(
      ['default' => TRUE, 'langcode' => '*', 'latest' => TRUE, 'references' => ['canonical::*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::CANONICAL],
      $this->edges()[Bridge\Node\UrlNode::for(self::EXAMPLE . "node/{$id}") . ' > ' . self::nodeId($this->about)] ?? NULL,
    );

    // The Graph tab shows a URL by itself, as plain text, not as a link.
    $node = new Bridge\Node\UrlNode(self::EXAMPLE . "node/{$id}", self::EXAMPLE);
    self::assertSame(['#plain_text' => self::EXAMPLE . "node/{$id}"], $this->container->get(GraphEntities::class)->link($node, $node->props()));
  }

  /**
   * Tests that an alias of the page is a URL on each base, which leads to the canonical URL of the page on that base.
   */
  public function testAlias(): void {
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/about-us'])->save();
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/unpublished', 'status' => FALSE])->save();

    $this->build(['node']);

    $nodeId = self::nodeId($this->about);
    $alias = Bridge\Node\UrlNode::for(self::LOCAL . 'about-us');
    self::assertSame(Id\NodeId::list([$alias, Bridge\Node\UrlNode::for(self::LOCAL . 'node/' . $this->about->id()), $nodeId]), $this->path($alias, $nodeId));
    self::assertSame(Bridge\Source\Edge\Relation::ALIAS, $this->edges()[$alias . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'node/' . $this->about->id())]['relation'] ?? NULL);
    self::assertNotNull($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us')), $nodeId));
    self::assertArrayNotHasKey(self::LOCAL . 'unpublished', $this->urlNodes());
  }

  /**
   * Tests that a URL node has the URL type.
   *
   * The node says whether the URL is the canonical URL of a page or an alias, however the URL is written. The same
   * applies when a link in the page adds the URL before the listeners of the page URLs do. Any other URL has no URL
   * type.
   */
  public function testUrlType(): void {
    $id = $this->about->id();
    PathAlias::create(['path' => "/node/{$id}", 'alias' => '/about-us'])->save();
    $this->about->set('body', ['value' => "<a href=\"/About-Us\">Alias</a> <a href=\"/NODE/{$id}\">Own</a> <a href=\"/nowhere\">No page</a>", 'format' => 'full_html'])->save();

    $this->build(['node']);

    $urls = $this->urlNodes();
    foreach ([self::LOCAL, self::EXAMPLE] as $base) {
      self::assertSame(Bridge\Url\UrlType::Canonical->value, $urls[$base . "node/{$id}"]['urlType'] ?? NULL);
      self::assertSame(Bridge\Url\UrlType::Alias->value, $urls[$base . 'about-us']['urlType'] ?? NULL);
    }
    self::assertArrayHasKey(self::LOCAL . 'nowhere', $urls);
    self::assertArrayNotHasKey('urlType', $urls[self::LOCAL . 'nowhere']);

    // As read back from the store, a URL node has the URL type.
    $types = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Bridge\Node\UrlNode) {
        $types[$node->url] = $node->urlType;
      }
    }
    self::assertSame(Bridge\Url\UrlType::Alias, $types[self::LOCAL . 'about-us']);
    self::assertNull($types[self::LOCAL . 'nowhere']);
  }

  /**
   * Tests that with the canonical URLs of a page as carriers, Used by passes through to the aliases of the page.
   *
   * Used by does not list the canonical URLs.
   */
  public function testCanonicalUrlCarriers(): void {
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/about-us'])->save();

    $this->build(['node']);

    $carriers = [Filter\Selector::ofProps(['type' => Bridge\Node\UrlNode::NODE_TYPE, 'urlType' => Bridge\Url\UrlType::Canonical->value])];
    $ends = [];
    foreach ((new Bridge\Usage\UsageResolver($this->graph))->usedBy(self::nodeId($this->about), [], $carriers, reach: Bridge\Usage\Reach::Direct) as $usage) {
      $ends[] = $usage->end->node->id()->value;
    }
    self::assertEqualsCanonicalizing([Bridge\Node\UrlNode::for(self::LOCAL . 'about-us')->value, Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us')->value], $ends);

    // The defaults list the same, as the canonical URLs of a page are carriers, not anchors.
    $defaults = Preset::defaults();
    $ends = [];
    foreach ((new Bridge\Usage\UsageResolver($this->graph))->usedBy(self::nodeId($this->about), $defaults->usedByAnchors, $defaults->usedByCarriers, reach: $defaults->usedByReach) as $usage) {
      $ends[] = $usage->end->node->id()->value;
    }
    self::assertEqualsCanonicalizing([Bridge\Node\UrlNode::for(self::LOCAL . 'about-us')->value, Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us')->value], $ends);
  }

  /**
   * Tests that a page an anonymous visitor cannot see (Visitor) has no URL in the graph.
   *
   * Here the page is unpublished. The graph has no canonical URL, no alias, and no redirect to the page.
   */
  public function testUnpublished(): void {
    $draft = Node::create(['type' => 'page', 'title' => 'Draft', 'status' => FALSE]);
    $draft->save();
    PathAlias::create(['path' => '/node/' . $draft->id(), 'alias' => '/draft'])->save();
    $this->createRedirect('old-draft', 'internal:/node/' . $draft->id());

    $this->build(['node', 'redirect']);

    $urls = $this->urlNodes();
    self::assertArrayNotHasKey(self::LOCAL . 'node/' . $draft->id(), $urls);
    self::assertArrayNotHasKey(self::LOCAL . 'draft', $urls);
    self::assertArrayNotHasKey(self::LOCAL . 'old-draft', $urls);
    self::assertArrayHasKey(self::LOCAL . 'node/' . $this->about->id(), $urls, 'The page they can see has its URL');
  }

  /**
   * Tests that the source of a redirect is a URL on each base, which leads to the redirect destination.
   *
   * The destination is a path (here an alias, then the page), or the page of an entity. No search follows a redirect
   * that is turned off. A redirect to another site leads nowhere.
   */
  public function testRedirects(): void {
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/about-us'])->save();
    $toAlias = $this->createRedirect('old-about', 'internal:/about-us');
    $this->createRedirect('older-about', 'entity:node/' . $this->about->id());
    $this->createRedirect('disabled', 'internal:/about-us', FALSE);
    $this->createRedirect('elsewhere', 'https://elsewhere.com/about');
    $this->createRedirect('absolute', 'https://example.com/about-us');

    $this->build(['node', 'redirect']);

    $nodeId = self::nodeId($this->about);
    $old = Bridge\Node\UrlNode::for(self::EXAMPLE . 'old-about');
    self::assertSame(Id\NodeId::list([$old, Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us'), Bridge\Node\UrlNode::for(self::EXAMPLE . 'node/' . $this->about->id()), $nodeId]), $this->path($old, $nodeId));
    self::assertNotNull($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for(self::LOCAL . 'older-about')), $nodeId));
    // On every base, to the one URL the redirect names.
    self::assertSame(Id\NodeId::list([Bridge\Node\UrlNode::for(self::LOCAL . 'absolute'), Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us')]), \array_slice($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for(self::LOCAL . 'absolute')), $nodeId) ?? [], 0, 2));
    self::assertNull($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for(self::LOCAL . 'disabled')), $nodeId));
    self::assertNull($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for(self::LOCAL . 'disabled')), $nodeId, TRUE));
    self::assertArrayHasKey(self::LOCAL . 'elsewhere', $this->urlNodes(), 'Its source is a URL of the site all the same');

    // A link to the old URL. The path on the Graph tab names each hop.
    $page = Node::create(['type' => 'page', 'title' => 'Old link', 'body' => ['value' => '<a href="/old-about">About</a>', 'format' => 'full_html']]);
    $page->save();
    $this->graph = $this->newGraph();
    $this->build(['node', 'redirect']);
    self::assertSame('Body › ' . self::LOCAL . 'old-about › Redirect › ' . self::LOCAL . 'about-us › URL alias › ' . self::LOCAL . 'node/' . $this->about->id() . ' › Canonical URL', $this->pathText($page, $this->about));

    // The redirect uses the source URLs.
    $edges = $this->edges();
    self::assertSame(['default' => TRUE, 'field' => 'redirect_source', 'langcode' => '*', 'latest' => TRUE, 'references' => ['redirect-source:redirect_source:*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::REDIRECT_SOURCE], $edges[self::nodeId($toAlias) . ' > ' . $old] ?? NULL);
    self::assertSame(Bridge\Source\Edge\Relation::REDIRECT, $edges[$old . ' > ' . Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us')]['relation'] ?? NULL);

    // Nothing else: no canonical URL for the redirect (the edit form), and no separate edge from the redirect to the
    // redirect destination.
    $own = [];
    foreach (\array_keys($edges) as $edge) {
      if (\in_array(self::nodeId($toAlias)->value, \explode(' > ', $edge), TRUE)) {
        $own[] = $edge;
      }
    }
    self::assertEqualsCanonicalizing([
      self::nodeId($toAlias) . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'old-about'),
      self::nodeId($toAlias) . ' > ' . $old,
    ], $own);
  }

  /**
   * Tests that text links to pages of the site.
   *
   * A link uses the canonical URL, an alias or a redirect, root relative or absolute on any base. Each link is the
   * absolute URL, which leads to the page. A link to another site, or to a file, is not a site URL.
   */
  public function testTextLinks(): void {
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/about-us'])->save();
    $this->createRedirect('old-about', 'internal:/about-us');
    $links = [
      '/node/' . $this->about->id(),
      '/about-us/?utm_source=x#team',
      'https://EXAMPLE.com/old-about',
      '//localhost/about-us',
      'https://elsewhere.com/about-us',
      $this->container->get('file_url_generator')->generateString('public://brochure.pdf'),
      'mailto:someone@example.com',
      '/contact',
    ];
    $page = Node::create([
      'type' => 'page',
      'title' => 'Links',
      'body' => [
        'value' => \implode('', \array_map(static fn (string $link): string => "<p><a href=\"{$link}\">Link</a></p>", $links)),
        'format' => 'full_html',
      ],
    ]);
    $page->save();

    $this->build(['node', 'redirect']);

    $edges = $this->edges();
    $linked = [];
    foreach ($this->urlNodes() as $url => $props) {
      if (isset($edges[self::nodeId($page) . ' > ' . Bridge\Node\UrlNode::for($url)])) {
        $linked[] = $url;
      }
    }
    \sort($linked);
    self::assertSame([
      self::LOCAL . 'about-us',
      self::LOCAL . 'contact',
      self::LOCAL . 'node/' . $this->about->id(),
      self::EXAMPLE . 'old-about',
    ], $linked, 'Not the other site, the file or the mail address; one node for the alias, however it is written');
    self::assertSame(['default' => TRUE, 'field' => 'body', 'langcode' => '*', 'latest' => TRUE, 'references' => ['link:body:*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::LINK], $edges[self::nodeId($page) . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'contact')]);
    // The page on the other site is a separate remote node.
    self::assertSame('body', $edges[self::nodeId($page) . ' > ' . $this->remote('https://elsewhere.com/about-us')]['field'] ?? NULL);

    // Direct uses pass through the URLs, which are locators, to the page. Direct uses also pass through the source URL
    // of the redirect, which leads on to the redirect destination, not back to the redirect.
    $uses = [];
    foreach ((new Bridge\Usage\UsageResolver($this->graph))->uses(self::nodeId($page), [Filter\Selector::ofProps(['type' => 'node'])], [Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Embedded->value]), Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Locator->value])], reach: Bridge\Usage\Reach::Direct) as $usage) {
      $uses[$usage->end->node->id()->value] = \count($usage->trail);
    }
    self::assertArrayHasKey(self::nodeId($this->about)->value, $uses);
    self::assertSame([], preg_grep('/^drupal:(entity:redirect|url):/', \array_keys($uses)));
  }

  /**
   * Tests that a link path is written the same way the site writes the resolved path.
   *
   * The comparison ignores case, as Drupal does. An alias is written as stored, the source of a redirect as stored, and
   * the path of a route is built again. So each way of writing a path that Drupal treats as the same is one URL, which
   * leads on to the page.
   */
  public function testLinkPaths(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_links', 'type' => 'link', 'cardinality' => -1])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_links', 'label' => 'Links'])->save();
    $id = $this->about->id();
    PathAlias::create(['path' => '/node/' . $id, 'alias' => '/about-us'])->save();
    $this->createRedirect('Old-About', 'internal:/About-Us');
    $links = ['/About-Us', 'https://EXAMPLE.com/ABOUT-US/', '/old-about', '/NODE/' . $id, '/a/../node/' . $id, '/Contact'];
    $page = Node::create([
      'type' => 'page',
      'title' => 'Links',
      'body' => [
        'value' => \implode('', \array_map(static fn (string $link): string => "<a href=\"{$link}\">Link</a>", $links)),
        'format' => 'full_html',
      ],
      'field_links' => [['uri' => 'internal:/ABOUT-us'], ['uri' => 'http://localhost/OLD-ABOUT']],
    ]);
    $page->save();

    $this->build(['node', 'redirect']);

    $linked = [];
    foreach ($this->edges() as $edge => $props) {
      [$from, $to] = \explode(' > ', $edge);
      // An edge from both fields is one edge, with each field in the references.
      $references = $from === self::nodeId($page)->value && \is_array($props['references']) ? $props['references'] : [];
      foreach (\array_filter($references, \is_string(...)) as $reference) {
        $linked[\explode(':', $reference)[1]][] = $to;
      }
    }
    self::assertEqualsCanonicalizing([
      (string) Bridge\Node\UrlNode::for(self::LOCAL . 'about-us'),
      (string) Bridge\Node\UrlNode::for(self::EXAMPLE . 'about-us'),
      (string) Bridge\Node\UrlNode::for(self::LOCAL . 'Old-About'),
      (string) Bridge\Node\UrlNode::for(self::LOCAL . 'node/' . $id),
      (string) Bridge\Node\UrlNode::for(self::LOCAL . 'Contact'),
    ], $linked['body'] ?? [], 'No route, alias or redirect for /Contact: as written');
    self::assertEqualsCanonicalizing([
      (string) Bridge\Node\UrlNode::for(self::LOCAL . 'about-us'),
      (string) Bridge\Node\UrlNode::for(self::LOCAL . 'Old-About'),
    ], $linked['field_links'] ?? []);
    // The redirect destination is the alias too.
    $old = Bridge\Node\UrlNode::for(self::LOCAL . 'Old-About');
    self::assertSame(Id\NodeId::list([$old, Bridge\Node\UrlNode::for(self::LOCAL . 'about-us'), Bridge\Node\UrlNode::for(self::LOCAL . 'node/' . $id), self::nodeId($this->about)]), $this->path($old, self::nodeId($this->about)));
  }

  /**
   * Tests that the paths the site writes itself agree with the links to them.
   *
   * The paths are an alias, the source of a redirect, and the canonical page of an entity. Each is written the same way
   * as the links, so each is one URL however written:
   * - an alias, as stored.
   * - a redirect from the path of a page, at the page URL.
   * - a redirect with a query, at the path.
   * - a host with a trailing dot, as the same host.
   */
  public function testSitePaths(): void {
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/About-Us'])->save();
    $other = Node::create(['type' => 'page', 'title' => 'Other']);
    $other->save();
    $fromPage = $this->createRedirect('Node/' . $other->id(), 'internal:/about-us');
    $promo = Redirect::create([
      'redirect_source' => ['path' => 'Promo', 'query' => ['campaign' => 'spring']],
      'redirect_redirect' => ['uri' => 'internal:/about-us'],
      'language' => 'und',
      'status_code' => 301,
    ]);
    $promo->save();
    $links = ['/about-us', 'http://localhost./ABOUT-US', '/PROMO?campaign=spring', '/node/' . $other->id()];
    $page = Node::create([
      'type' => 'page',
      'title' => 'Links',
      'body' => [
        'value' => \implode('', \array_map(static fn (string $link): string => "<a href=\"{$link}\">Link</a>", $links)),
        'format' => 'full_html',
      ],
    ]);
    $page->save();

    $this->build(['node', 'redirect']);

    $edges = $this->edges();
    $alias = Bridge\Node\UrlNode::for(self::LOCAL . 'About-Us');
    $otherUrl = Bridge\Node\UrlNode::for(self::LOCAL . 'node/' . $other->id());
    $promoUrl = Bridge\Node\UrlNode::for(self::LOCAL . 'Promo');
    $linked = [];
    foreach ($edges as $edge => $props) {
      [$from, $to] = \explode(' > ', $edge);
      if ($from === self::nodeId($page)->value && ($props['field'] ?? NULL) === 'body') {
        $linked[] = $to;
      }
    }
    self::assertEqualsCanonicalizing([(string) $alias, (string) $promoUrl, (string) $otherUrl], $linked);
    self::assertSame(Bridge\Source\Edge\Relation::ALIAS, $edges[$alias . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'node/' . $this->about->id())]['relation'] ?? NULL, 'The alias as stored');
    // The canonical URL of the page is the source of the redirect, so the page and the redirect come from the one URL.
    self::assertSame(Bridge\Source\Edge\Relation::CANONICAL, $edges[$otherUrl . ' > ' . self::nodeId($other)]['relation'] ?? NULL);
    self::assertSame('redirect_source', $edges[self::nodeId($fromPage) . ' > ' . $otherUrl]['field'] ?? NULL);
    self::assertSame(Bridge\Source\Edge\Relation::REDIRECT, $edges[$otherUrl . ' > ' . $alias]['relation'] ?? NULL);
    self::assertArrayNotHasKey(self::LOCAL . 'Node/' . $other->id(), $this->urlNodes());
    self::assertSame('redirect_source', $edges[self::nodeId($promo) . ' > ' . $promoUrl]['field'] ?? NULL);
  }

  /**
   * Tests that the paths are resolved again when an alias or redirect changes.
   *
   * The resolved path is kept until an alias or a redirect is saved or deleted, then resolved again. An entity synced
   * later in the same process is read with the new paths.
   */
  public function testPathsResolvedAgain(): void {
    $paths = $this->container->get(Bridge\Url\InboundPaths::class);
    self::assertSame('/new-page', $paths->resolve('/new-page', 'en'));

    $alias = PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/New-Page']);
    $alias->save();
    self::assertSame('/New-Page', $paths->resolve('/new-page', 'en'));
    $alias->delete();
    self::assertSame('/new-page', $paths->resolve('/new-page', 'en'));

    self::assertSame('/gone', $paths->resolve('/gone', 'en'));
    $redirect = $this->createRedirect('Gone', 'internal:/node/' . $this->about->id(), FALSE);
    self::assertSame('/Gone', $paths->resolve('/gone', 'en'), 'A redirect disabled is in the graph all the same');
    $redirect->delete();
    self::assertSame('/gone', $paths->resolve('/gone', 'en'));

    // The path of a route, however written, as the route writes the path.
    self::assertSame('/node/' . $this->about->id(), $paths->resolve('/NODE/' . $this->about->id() . '/', 'en'));
    self::assertSame('/', $paths->resolve('', 'en'));
  }

  /**
   * Tests that a page in another language is at the language prefix, and so are the aliases in that language.
   *
   * An alias without a language is at every prefix.
   */
  public function testTranslations(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->container->get('language_manager')->reset();
    $about = Node::load($this->about->id());
    self::assertInstanceOf(Node::class, $about);
    $this->about = $about;
    $this->about->addTranslation('fr', ['title' => 'À propos'])->save();
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/a-propos', 'langcode' => 'fr'])->save();
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/team', 'langcode' => 'und'])->save();

    $this->build(['node']);

    $id = $this->about->id();
    $urls = \array_keys($this->urlNodes());
    foreach (["node/{$id}", "fr/node/{$id}", 'fr/a-propos', 'team', 'fr/team'] as $path) {
      self::assertContains(self::LOCAL . $path, $urls);
    }
    self::assertNotContains(self::LOCAL . 'a-propos', $urls);
    self::assertSame(
      ['default' => TRUE, 'langcode' => 'fr', 'latest' => TRUE, 'references' => ['canonical::fr:default+latest'], 'relation' => Bridge\Source\Edge\Relation::CANONICAL],
      $this->edges()[Bridge\Node\UrlNode::for(self::LOCAL . "fr/node/{$id}") . ' > ' . self::nodeId($this->about)] ?? NULL,
    );
    self::assertNotNull($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for(self::LOCAL . 'fr/a-propos')), self::nodeId($this->about), FALSE, 'fr'));
  }

  /**
   * Tests that each kind of URL is a separate feature.
   *
   * When a feature is turned off, the nodes the feature finds are not in the graph.
   */
  public function testFeatures(): void {
    PathAlias::create(['path' => '/node/' . $this->about->id(), 'alias' => '/about-us'])->save();
    $this->createRedirect('old-about', 'entity:node/' . $this->about->id());
    Node::create(['type' => 'page', 'title' => 'Links', 'body' => ['value' => '<a href="/contact">Contact</a>', 'format' => 'full_html']])->save();

    $features = [
      Bridge\Source\EventListener\CanonicalUrlListener::ID => self::LOCAL . 'node/' . $this->about->id(),
      Bridge\Source\EventListener\PathAliasListener::ID => self::LOCAL . 'about-us',
      Bridge\Source\EventListener\RedirectListener::ID => self::LOCAL . 'old-about',
      Bridge\Source\EventListener\LinkedUrlListener::ID => self::LOCAL . 'contact',
    ];
    foreach ($features as $feature => $url) {
      $this->enableFeatures(\array_values(\array_diff(Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), [$feature])));
      $this->graph = $this->newGraph();
      $this->build(['node', 'redirect']);

      $found = \array_keys($this->urlNodes());
      foreach ($features as $other => $otherUrl) {
        // The alias and the redirect lead to the canonical URL of a page, which is there even when the canonical-url
        // feature is off.
        if ($other === $feature && $feature !== Bridge\Source\EventListener\CanonicalUrlListener::ID) {
          self::assertNotContains($otherUrl, $found, "{$feature} off");
        }
        elseif ($other !== $feature) {
          self::assertContains($otherUrl, $found, "{$other}, with {$feature} off");
        }
      }
      if ($feature === Bridge\Source\EventListener\CanonicalUrlListener::ID) {
        self::assertArrayNotHasKey(Bridge\Node\UrlNode::for($url) . ' > ' . self::nodeId($this->about), $this->edges());
      }
    }
  }

  /**
   * Tests that rendered pages link on.
   *
   * When enabled (the feature is disabled by default), each page is rendered as an anonymous visitor sees it. The
   * links and resources of the page are linked from the entity as `page-link`, the same as the links in text, to a page
   * of the site or of another site. A page the visitor cannot see is skipped.
   */
  public function testRenderedPages(): void {
    EntityViewDisplay::create(['targetEntityType' => 'node', 'bundle' => 'page', 'mode' => 'default', 'status' => TRUE])
      ->setComponent('body', ['type' => 'text_default'])
      ->save();
    $page = Node::create([
      'type' => 'page',
      'title' => 'Links',
      'body' => ['value' => '<a href="/contact">Contact</a><img src="https://elsewhere.com/cat.jpg">', 'format' => 'full_html'],
    ]);
    $page->save();
    $hidden = Node::create([
      'type' => 'page',
      'title' => 'Hidden',
      'status' => FALSE,
      'body' => ['value' => '<a href="/contact">Contact</a>', 'format' => 'full_html'],
    ]);
    $hidden->save();
    $contact = self::nodeId($page) . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'contact');

    $this->build(['node']);
    self::assertSame(['link:body:*:default+latest'], $this->edges()[$contact]['references'] ?? NULL);

    $this->setFeature(Bridge\Source\EventListener\RenderedPageListener::ID, TRUE);
    $this->graph = $this->newGraph();
    $this->build(['node']);

    $edges = $this->edges();
    self::assertSame(['link:body:*:default+latest', 'page-link::*:default+latest'], $edges[$contact]['references'] ?? NULL);
    self::assertSame(['link:body:*:default+latest', 'page-link::*:default+latest'], $edges[self::nodeId($page) . ' > ' . $this->remote('https://elsewhere.com/cat.jpg')]['references'] ?? NULL);
    self::assertSame(['link:body:*:default+latest'], $edges[self::nodeId($hidden) . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'contact')]['references'] ?? NULL);
  }

  /**
   * Tests that an entity whose page is a URL of another site is not rendered.
   *
   * The entity class returns http://example.com for the canonical URL, which is not a route of the site.
   */
  public function testRenderedPageExternal(): void {
    $this->enableModules(['entity_test']);
    $this->installEntitySchema('entity_test_external');
    $this->letVisitorsView();
    $entity = EntityTestExternal::create(['name' => 'Elsewhere']);
    $entity->save();
    self::assertFalse($entity->toUrl('canonical')->isRouted());

    $this->setFeature(Bridge\Source\EventListener\RenderedPageListener::ID, TRUE);
    $this->graph = $this->newGraph();
    $this->build(['entity_test_external']);

    $from = self::nodeId($entity) . ' > ';
    $pageLinks = [];
    foreach ($this->edges() as $edge => $props) {
      $references = $props['references'] ?? [];
      if (\str_starts_with($edge, $from) && \is_array($references) && \in_array('page-link::*:default+latest', $references, TRUE)) {
        $pageLinks[] = $edge;
      }
    }
    self::assertSame([], $pageLinks);
  }

  /**
   * Tests that rendered view modes link on.
   *
   * When enabled (the feature is disabled by default), each entity is rendered in each view mode. The links of a mode
   * are linked from the entity as `view-mode-link` with the `viewMode`, the same as the links in text. A rendering is
   * not a page, so an unpublished entity is rendered too. The renderings are made as an anonymous visitor, and the user
   * is switched back after.
   */
  public function testRenderedViewModes(): void {
    EntityViewDisplay::create(['targetEntityType' => 'node', 'bundle' => 'page', 'mode' => 'default', 'status' => TRUE])->save();
    EntityViewDisplay::create(['targetEntityType' => 'node', 'bundle' => 'page', 'mode' => 'teaser', 'status' => TRUE])
      ->setComponent('body', ['type' => 'text_default'])
      ->save();
    $hidden = Node::create([
      'type' => 'page',
      'title' => 'Hidden',
      'status' => FALSE,
      'body' => ['value' => '<a href="/contact">Contact</a>', 'format' => 'full_html'],
    ]);
    $hidden->save();
    $contact = self::nodeId($hidden) . ' > ' . Bridge\Node\UrlNode::for(self::LOCAL . 'contact');

    $this->setFeature(Bridge\Source\EventListener\RenderedViewModesListener::ID, TRUE);
    $this->graph = $this->newGraph();
    $this->container->get('current_user')->setAccount(new UserSession(['uid' => 5, 'roles' => ['authenticated']]));
    $this->build(['node']);

    self::assertSame(5, (int) $this->container->get('current_user')->id());
    self::assertSame(['link:body:*:default+latest', 'view-mode-link::*:default+latest'], $this->edges()[$contact]['references'] ?? NULL);
    self::assertSame('teaser', $this->edges()[$contact]['viewMode'] ?? NULL, 'Not the default mode, which does not show the body');
  }

  /**
   * Tests that the root of each base URL, in each language, leads to the front page.
   *
   * The front page leads to the page the site settings make the front page.
   */
  public function testFrontPage(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->config('system.site')->set('page.front', '/node/' . $this->about->id())->save();

    $this->build(['node']);

    $nodeId = self::nodeId($this->about);
    $props = [];
    foreach ($this->graph->nodes() as $node => $nodeProps) {
      if ($node instanceof Bridge\Node\FrontNode) {
        $props = self::withoutOrigins($nodeProps->toArray());
      }
    }
    self::assertSame(['type' => 'front', 'kind' => Bridge\Node\EntityKind::Locator->value, 'label' => 'Front page', 'path' => '/node/' . $this->about->id()], $props);
    foreach ([self::LOCAL, self::EXAMPLE, self::LOCAL . 'fr'] as $root) {
      self::assertSame(Id\NodeId::list([Bridge\Node\UrlNode::for($root), Bridge\Node\FrontNode::ID]), \array_slice($this->path(Id\NodeId::of(Bridge\Node\UrlNode::for($root)), $nodeId) ?? [], 0, 2), $root);
    }
    $edges = $this->edges();
    self::assertSame(['default' => TRUE, 'langcode' => 'fr', 'latest' => TRUE, 'references' => ['front-page::fr:default+latest'], 'relation' => Bridge\Source\Edge\Relation::FRONT_PAGE], $edges[Bridge\Node\UrlNode::for(self::LOCAL . 'fr') . ' > ' . Bridge\Node\FrontNode::ID] ?? NULL);
    self::assertSame(Bridge\Source\Edge\Relation::FRONT_PAGE_PATH, $edges[Bridge\Node\FrontNode::ID . ' > ' . Bridge\Node\UrlNode::for(self::EXAMPLE . 'node/' . $this->about->id())]['relation'] ?? NULL);
  }

  /**
   * Tests that Direct uses pass through the front page to the page behind, unless the front page is an anchor.
   *
   * As an anchor, the front page stops Direct uses.
   */
  public function testFrontPageAnchor(): void {
    $this->config('system.site')->set('page.front', '/node/' . $this->about->id())->save();
    $home = Node::create(['type' => 'page', 'title' => 'Home link', 'body' => ['value' => '<a href="/">Home</a>', 'format' => 'full_html']]);
    $home->save();

    $this->build(['node']);

    self::assertContains(self::nodeId($this->about)->value, $this->directUses($home, ['node']), 'Through the front page to the page');
    self::assertContains(Bridge\Node\FrontNode::ID, $this->directUses($home, ['node', 'front']));
    self::assertNotContains(self::nodeId($this->about), $this->directUses($home, ['node', 'front']), 'Not past the front page');

    // The path to the page shows each URL on the way by itself, unlinked, and each hop by what the hop is. The front
    // page is linked to the page.
    self::assertSame('Body › ' . self::LOCAL . ' › Front page › Front page › Default front page › ' . self::LOCAL . 'node/' . $this->about->id() . ' › Canonical URL', $this->pathText($home, $this->about));
    $html = $this->pathHtml($home, $this->about);
    self::assertStringContainsString('>Front page</a>', $html);
    self::assertStringNotContainsString('href="' . self::LOCAL, $html, 'No URL is a link');
    // Each node is a badge of the node kind, and each reference is an edge. The separators are for the eye only.
    self::assertSame(2, \substr_count($html, 'class="graph-path__node graph-badge graph-badge--url"'));
    self::assertSame(1, \substr_count($html, 'class="graph-path__node graph-badge graph-badge--front"'));
    self::assertSame(4, \substr_count($html, 'class="graph-path__edge"'), 'Body, Front page, Default front page, Canonical URL');
    self::assertSame(6, \substr_count($html, '<span class="graph-path__separator" aria-hidden="true">'));
  }

  /**
   * Tests that the items of a link field lead where the uris do.
   *
   * A uri can be a typed path, the page of an entity or a route at the site URL, the front page, a URL of the site as
   * written, or a page or video on another site. A uri that is not a page leads nowhere.
   */
  public function testLinkFields(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_links', 'type' => 'link', 'cardinality' => -1])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_links', 'label' => 'Links'])->save();
    $id = $this->about->id();
    $uris = [
      'internal:/about-us?tab=team#people' => Bridge\Node\UrlNode::for(self::LOCAL . 'about-us')->value,
      "entity:node/{$id}" => Bridge\Node\UrlNode::for(self::LOCAL . "node/{$id}")->value,
      "route:entity.node.canonical;node={$id}" => Bridge\Node\UrlNode::for(self::LOCAL . "node/{$id}")->value,
      'route:<front>' => Bridge\Node\FrontNode::ID,
      'internal:/' => Bridge\Node\UrlNode::for(self::LOCAL)->value,
      'base:contact' => Bridge\Node\UrlNode::for(self::LOCAL . 'contact')->value,
      'https://example.com/old-about' => Bridge\Node\UrlNode::for(self::EXAMPLE . 'old-about')->value,
      'https://www.elsewhere.com/page?utm_source=x' => $this->remote('https://www.elsewhere.com/page'),
      'https://youtu.be/dQw4w9WgXcQ' => 'remote:youtube:dQw4w9WgXcQ',
      'route:<nolink>' => NULL,
      'mailto:someone@example.com' => NULL,
      'tel:+61400000000' => NULL,
    ];
    $page = Node::create(['type' => 'page', 'title' => 'Links', 'field_links' => \array_map(static fn (string $uri): array => ['uri' => $uri], \array_keys($uris))]);
    $page->save();

    $this->build(['node']);

    $to = [];
    foreach ($this->edges() as $edge => $props) {
      [$from, $target] = \explode(' > ', $edge);
      // Skip the links to other sites as written, which lead to the remote nodes.
      if ($from === self::nodeId($page)->value && ($props['field'] ?? NULL) === 'field_links' && !\str_starts_with($target, Bridge\Node\VerbatimLinkNode::PREFIX)) {
        $to[] = $target;
      }
    }
    $expected = $uris |> \array_filter(...) |> \array_unique(...) |> \array_values(...);
    self::assertEqualsCanonicalizing($expected, $to);
  }

  /**
   * Gets the nodes an entity uses with Direct reach, and the carriers the module installs.
   *
   * The carriers are the embedded entities, the site URLs and the front page.
   *
   * @phpstan-param list<string> $anchors
   *
   * @return list<string>
   *   The listed node ids.
   */
  private function directUses(Node $node, array $anchors): array {
    $ends = [];
    foreach ((new Bridge\Usage\UsageResolver($this->graph))->uses(self::nodeId($node), \array_map(static fn (string $type): Filter\Selector => Filter\Selector::ofProps(['type' => $type]), $anchors), [Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Embedded->value]), Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Locator->value])], reach: Bridge\Usage\Reach::Direct) as $usage) {
      $ends[] = $usage->end->node->id()->value;
    }

    return $ends;
  }

  /**
   * Renders the Graph tab path of a Direct use, as HTML.
   *
   * @param \Drupal\node\Entity\Node $from
   *   The entity that uses the other entity.
   * @param \Drupal\node\Entity\Node $to
   *   The entity used.
   */
  private function pathHtml(Node $from, Node $to): string {
    foreach ((new Bridge\Usage\UsageResolver($this->graph))->uses(self::nodeId($from), [Filter\Selector::ofProps(['type' => 'node'])], [Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Embedded->value]), Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Locator->value])], reach: Bridge\Usage\Reach::Direct) as $usage) {
      if ($usage->end->node->id() === self::nodeId($to)) {
        $path = $this->container->get(GraphEntities::class)->path($usage, Bridge\Node\DrupalEntityNode::fromEntity($from));

        return (string) $this->container->get('renderer')->renderInIsolation($path);
      }
    }
    self::fail('No use of ' . $to->label());
  }

  /**
   * Renders the Graph tab path of a Direct use, as text.
   *
   * @param \Drupal\node\Entity\Node $from
   *   The entity that uses the other entity.
   * @param \Drupal\node\Entity\Node $to
   *   The entity used.
   */
  private function pathText(Node $from, Node $to): string {
    return \trim(preg_replace('/\s+/', ' ', \html_entity_decode(\strip_tags($this->pathHtml($from, $to)))));
  }

  private function createRedirect(string $source, string $uri, bool $enabled = TRUE): Redirect {
    $redirect = Redirect::create([
      'redirect_source' => ['path' => $source],
      'redirect_redirect' => ['uri' => $uri],
      'language' => 'und',
      'status_code' => 301,
      'enabled' => $enabled,
    ]);
    $redirect->save();

    return $redirect;
  }

  /**
   * Gets the node id of a page on another site.
   */
  private function remote(string $url): string {
    return Source\Remote\RemoteNode::of((new Source\Remote\RemoteUrls())->resource($url) ?? throw new \LogicException($url))->id()->value;
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The URL node props, keyed by URL, sorted by URL, as read back.
   */
  private function urlNodes(): array {
    $nodes = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Bridge\Node\UrlNode) {
        $nodes[$node->url] = self::withoutOrigins($props->toArray());
        \ksort($nodes[$node->url]);
      }
    }
    \ksort($nodes);

    return $nodes;
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The edge props, keyed by "from > to".
   */
  private function edges(): array {
    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      \ksort($props);
      $edges["{$from} > {$to}"] = self::withoutOrigins($props);
    }

    return $edges;
  }

}

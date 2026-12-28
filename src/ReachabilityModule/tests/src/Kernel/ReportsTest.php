<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Node\NodeInterface as GraphNodeInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\Core\Routing\RouteMatch;
use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\reachability\EventSubscriber\ReportsSubscriber;
use Drupal\reachability\Export;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Fetch\FetchRedirect;
use Drupal\reachability\Fetch\FetchRedirects;
use Drupal\reachability\Fetch\FetchResult;
use Drupal\reachability\Form\ReachabilitySettingsForm;
use Drupal\reachability\Form\ReportFilterForm;
use Drupal\reachability\Plugin\Menu\LocalAction\ExportLocalAction;
use Drupal\reachability\Plugin\Menu\LocalTask\ReachabilityLocalTask;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\HistoryRoutes;
use Drupal\reachability\Routing\ReportRouteEnhancer;
use Drupal\reachability\Routing\ReportRoutes;
use Drupal\reachability\Routing\ReportUrlValueResolver;
use Drupal\reachability\Routing\UrlFilterValueResolver;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Settings\ReachabilityTabStatus;
use Drupal\reachability\Sync\UrlSync;
use Drupal\reachability\Sync\UrlSyncResult;
use Drupal\reachability\Ui\Hook\EntityTabs;
use Drupal\reachability\Ui\Hook\ReportLinks;
use Drupal\reachability\Ui\Hook\TabStatus;
use Drupal\reachability\Ui\ReachabilityUiPass;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrl;
use Drupal\reachability\Url\TrackedUrls;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\reachability\Log\RecordingLogger;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use function Safe\fclose;
use function Safe\fopen;
use function Safe\ob_get_clean;
use function Safe\ob_start;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * Tests the uses of each URL, and the Links and Media reports.
 *
 * A page links to other sites with a link field. Remote video media is of other sites. A URL can be both: a page links
 * to a video that a media item is of. The `link` and `media` columns of the URL table follow the uses as content
 * changes, and each report lists the URLs of the report's use.
 */
#[Attributes\CoversClass(GraphUrls::class)]
#[Attributes\CoversClass(UrlSync::class)]
#[Attributes\CoversClass(TrackedUrls::class)]
#[Attributes\CoversClass(ExportLocalAction::class)]
#[Attributes\CoversClass(Reports\ReachabilityReport::class)]
#[Attributes\CoversClass(Reports\EnabledReports::class)]
#[Attributes\CoversClass(Reports\UrlReport::class)]
#[Attributes\CoversClass(Reports\UrlReportTable::class)]
#[Attributes\CoversClass(Reports\UrlFilter::class)]
#[Attributes\CoversClass(Reports\FetchStatus::class)]
#[Attributes\CoversClass(Reports\UrlSort::class)]
#[Attributes\CoversClass(Reports\Controller\ReportControllerBase::class)]
#[Attributes\CoversClass(Reports\Pinto\LinksReport::class)]
#[Attributes\CoversClass(Reports\Pinto\MediaReport::class)]
#[Attributes\CoversClass(Export\ExportRoutes::class)]
#[Attributes\CoversClass(Export\ExportFill::class)]
#[Attributes\CoversClass(Export\ExportTable::class)]
#[Attributes\CoversClass(Export\Xlsx\XlsxFormat::class)]
#[Attributes\CoversClass(Export\Controller\ExportController::class)]
#[Attributes\CoversClass(ReportFilterForm::class)]
#[Attributes\CoversClass(ReportRouteEnhancer::class)]
#[Attributes\CoversClass(ReportUrlValueResolver::class)]
#[Attributes\CoversClass(UrlFilterValueResolver::class)]
#[Attributes\CoversClass(Export\FormatConverter::class)]
#[Attributes\CoversClass(ReachabilityUiPass::class)]
#[Attributes\CoversClass(ReportRoutes::class)]
#[Attributes\CoversClass(HistoryRoutes::class)]
#[Attributes\CoversClass(Reports\UrlHistories::class)]
#[Attributes\CoversClass(Reports\UrlHistoryView::class)]
#[Attributes\CoversClass(Reports\Pinto\UrlHistoryBlock::class)]
#[Attributes\CoversClass(Reports\Pinto\RedirectPath::class)]
#[Attributes\CoversClass(Reports\Controller\UrlHistoryController::class)]
#[Attributes\CoversClass(Reports\Controller\MediaHistoryController::class)]
#[Attributes\CoversClass(Reports\Controller\GraphNodeHistoryController::class)]
#[Attributes\CoversClass(Reports\Controller\EntityReachabilityController::class)]
#[Attributes\CoversClass(Reports\EntityUrls::class)]
#[Attributes\CoversClass(Reports\Pinto\EntityReachability::class)]
#[Attributes\CoversClass(EntityTabs::class)]
#[Attributes\CoversClass(ReportLinks::class)]
#[Attributes\CoversClass(ReachabilityLocalTask::class)]
#[Attributes\CoversClass(TabStatus::class)]
#[Attributes\CoversClass(ReportsSubscriber::class)]
#[Attributes\CoversClass(ReachabilitySettingsForm::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class ReportsTest extends KernelTestBase {

  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use SchemaCheckTestTrait;
  use UserCreationTrait;

  private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

  private const VIMEO = 'https://vimeo.com/76979871';

  private const PAGE = 'https://example.com/a';

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'link',
    'media',
    'node',
    'text',
    'filter',
    'pinto',
    'graph',
    'sm',
    'reachability',
  ];

  /**
   * The store of the `site` graph.
   */
  private AdapterGraphStore $default;

  /**
   * The source field of the remote video media type.
   */
  private string $sourceField;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
    // KernelTestBase registers a lock backend that grants every lock, so the sync lock is never held.
    $container->register('lock', DatabaseLockBackend::class)->addArgument(new Reference('database'));
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('reachability', [TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE, Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE]);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'graph', 'reachability']);

    // The thumbnail is downloaded later, so saving a media item fetches nothing.
    $type = $this->createMediaType('oembed:video', ['id' => 'remote_video', 'queue_thumbnail_downloads' => TRUE]);
    $this->sourceField = (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'field_link', 'entity_type' => 'node', 'type' => 'link', 'cardinality' => -1])->save();
    FieldConfig::create(['field_name' => 'field_link', 'entity_type' => 'node', 'bundle' => 'page'])->save();

    $default = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $default);
    $this->default = $default;
    $this->default->ensureSchema();
    $this->letVisitorsView();

    $site = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'updates' => GraphUpdates::Live->value]);
    $site->setSources(['drupal-entities'])->save();
    $this->config('graph.settings')->set('default-graph', 'site')->save();
    // The graph enables the features enabled by default, in the rebuilt container.
    $this->container->get('kernel')->rebuildContainer();
    $this->container->get('router.builder')->rebuild();
  }

  protected function tearDown(): void {
    $this->default->drop();
    parent::tearDown();
  }

  /**
   * Tests that the uses of each URL follow the content.
   *
   * A URL a page links to is a link. A URL a media item is of is media. A URL can be both. When the page no longer
   * links to the video, the video is media only. Saving content changes the graph, and the URL table follows the
   * graph.
   */
  public function testUses(): void {
    $page = $this->page('Talks', [self::PAGE, 'https://youtu.be/dQw4w9WgXcQ']);
    $video = $this->video('Keynote', self::VIDEO);
    $this->video('Interview', 'https://player.vimeo.com/video/76979871');
    // Saving content syncs the URLs of the content, so a sync of every URL adds nothing.
    self::assertSame(0, $this->sync()->added);
    self::assertSame([
      self::PAGE => ['link' => TRUE, 'media' => FALSE],
      self::VIMEO => ['link' => FALSE, 'media' => TRUE],
      self::VIDEO => ['link' => TRUE, 'media' => TRUE],
    ], $this->uses());

    $page->set('field_link', [['uri' => self::PAGE]])->save();
    $this->sync();
    self::assertSame([
      self::PAGE => ['link' => TRUE, 'media' => FALSE],
      self::VIMEO => ['link' => FALSE, 'media' => TRUE],
      self::VIDEO => ['link' => FALSE, 'media' => TRUE],
    ], $this->uses());

    // A page links to the video again: the video is both again.
    $recordings = $this->page('Recordings', [self::VIDEO]);
    $this->sync();
    self::assertSame(['link' => TRUE, 'media' => TRUE], $this->uses()[self::VIDEO]);

    // Each origin has a use: the media item is a media origin, and the pages are link origins.
    self::assertSame([
      'drupal:entity:media:' . $video->id() => ['link' => FALSE, 'media' => TRUE],
      'drupal:entity:node:' . $recordings->id() => ['link' => TRUE, 'media' => FALSE],
    ], $this->originUses(self::VIDEO));

    // A sync without changes writes nothing.
    $before = $this->uses();
    $result = $this->sync();
    self::assertSame([0, 0, 0], [$result->added, $result->removed, $result->changed]);

    // A sync of a table whose uses changed without the sync, such as a table of an earlier version, records the uses.
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $database->update(TrackedUrls::TABLE)->fields(['link' => 1, 'media' => 1, 'origins_hash' => ''])->execute();
    $database->update(TrackedUrls::ORIGIN_TABLE)->fields(['link' => 1, 'media' => 0])->execute();
    self::assertSame(3, $this->sync()->changed);
    self::assertSame($before, $this->uses());
    self::assertSame(['link' => FALSE, 'media' => TRUE], $this->originUses(self::VIDEO)['drupal:entity:media:' . $video->id()]);

    $video->delete();
    $this->sync();
    self::assertSame(['link' => TRUE, 'media' => FALSE], $this->uses()[self::VIDEO]);
  }

  /**
   * Tests the URLs of each report, with the filter, and the export.
   */
  public function testReports(): void {
    $page = $this->page('Talks', [self::PAGE, 'https://youtu.be/dQw4w9WgXcQ']);
    $video = $this->video('Keynote', self::VIDEO);
    $this->video('Interview', 'https://player.vimeo.com/video/76979871');
    $this->sync();
    $report = $this->container->get(Reports\UrlReport::class);

    $links = $report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter());
    self::assertSame(2, $links->total);
    self::assertSame([self::PAGE, self::VIDEO], \array_column($links->entries, 'url'));
    self::assertSame(['example.com', 'www.youtube.com'], \array_column($links->entries, 'host'));
    self::assertSame(['web', 'youtube'], \array_column($links->entries, 'provider'));

    $media = $report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter());
    self::assertSame([self::VIMEO, self::VIDEO], \array_column($media->entries, 'url'));
    // Each report lists the origins of the report's use, with the label and the page of the entity: the Media report
    // lists the media item of the video, and the Links report the page that links to the video.
    $origins = $media->entries[1]->origins;
    self::assertSame(['drupal:entity:media:' . $video->id()], \array_column($origins, 'id'));
    self::assertSame(['Keynote'], \array_column($origins, 'label'));
    $origins = $links->entries[1]->origins;
    self::assertSame(['drupal:entity:node:' . $page->id()], \array_column($origins, 'id'));
    self::assertSame(['Talks'], \array_column($origins, 'label'));
    self::assertSame($page->toUrl()->toString(), $origins[0]->url?->toString());

    // The host ignores case, but not `www.`, which can be another site. The search is part of the URL.
    self::assertSame([self::VIDEO], \array_column($report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter(host: 'WWW.YouTube.com'))->entries, 'url'));
    self::assertSame([], $report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter(host: 'youtube.com'))->entries);
    self::assertSame([self::PAGE], \array_column($report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter(search: 'example'))->entries, 'url'));
    self::assertSame([], $report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter(host: 'example.com'))->entries);
    // The provider ignores case. The providers of a report are each once, in order.
    self::assertSame([self::VIDEO], \array_column($report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter(provider: 'YouTube'))->entries, 'url'));
    self::assertSame([self::PAGE], \array_column($report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter(provider: 'web'))->entries, 'url'));
    self::assertSame(['vimeo', 'youtube'], $report->providers(Reports\ReachabilityReport::Media));
    self::assertSame(['provider' => 'vimeo'], Reports\UrlFilter::fromQuery(['provider' => ' Vimeo '])->query());
    // A page of URLs counts every URL that matches.
    $paged = $report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter(), 1, 1);
    self::assertSame([2, [self::VIDEO]], [$paged->total, \array_column($paged->entries, 'url')]);

    // The last fetch of each URL: none yet, then the status and time of the last fetch.
    self::assertSame([NULL, NULL], [$media->entries[1]->status, $media->entries[1]->fetched]);
    self::assertSame('Not fetched', (string) $media->entries[1]->statusText());
    $fetches = $this->container->get(Fetches::class);
    self::assertInstanceOf(Fetches::class, $fetches);
    $fetches->record(TrackedUrl::hash(self::VIDEO), FetchKind::Media, FetchResult::response(404), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    $fetches->record(TrackedUrl::hash(self::VIMEO), FetchKind::Media, FetchResult::failed('Timed out'), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    $media = $report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter());
    // The video is also a link: the Links report shows the last fetch of the page, which is another fetch.
    $videoLink = \array_values(\array_filter($report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter())->entries, static fn(Reports\UrlEntry $entry): bool => $entry->url === self::VIDEO));
    self::assertSame([NULL], \array_column($videoLink, 'status'));
    self::assertSame([0, 404], \array_column($media->entries, 'status'));
    self::assertSame([1767225600, 1767225600], \array_column($media->entries, 'fetched'));
    self::assertSame(['No response', '404'], \array_map(static fn(Reports\UrlEntry $entry): string => (string) $entry->statusText(), $media->entries));
    self::assertSame([Reports\FetchStatus::NoResponse, Reports\FetchStatus::ClientError], \array_map(static fn(Reports\UrlEntry $entry): Reports\FetchStatus => $entry->statusClass(), $media->entries));

    // The status filter: a class of statuses, a status code, no response, and not fetched.
    $byStatus = static fn(string $status): array => \array_column($report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter(status: $status))->entries, 'url');
    self::assertSame([self::VIDEO], $byStatus('4xx'));
    self::assertSame([self::VIDEO], $byStatus('404'));
    self::assertSame([], $byStatus('500'));
    self::assertSame([self::VIMEO], $byStatus('no-response'));
    self::assertSame([], $byStatus('not-fetched'));
    // The video's media fetch is not a fetch of its page, so the video is a link not fetched yet.
    self::assertSame([self::PAGE, self::VIDEO], \array_column($report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter(status: 'not-fetched'))->entries, 'url'));
    // A status that is not a class or a status code selects every URL.
    self::assertNull((new Reports\UrlFilter(status: 'teapot'))->status);
    self::assertSame(['status' => '404'], Reports\UrlFilter::fromQuery(['status' => '404'])->query());
    self::assertSame(['status' => '4xx'], Reports\UrlFilter::fromQuery(['status' => '4xx'])->query());
    // The order: by a column, ascending or descending, then by URL. A URL never fetched sorts as the lowest status.
    $sorted = static fn(Reports\ReachabilityReport $which, string $field, \SortDirection $direction = \SortDirection::Ascending): array => \array_column($report->entries($which, new Reports\UrlFilter(), sort: new Reports\UrlSort($field, $direction))->entries, 'url');
    self::assertSame([self::VIMEO, self::VIDEO], $sorted(Reports\ReachabilityReport::Media, 'url'));
    self::assertSame([self::VIDEO, self::VIMEO], $sorted(Reports\ReachabilityReport::Media, 'url', \SortDirection::Descending));
    self::assertSame([self::VIMEO, self::VIDEO], $sorted(Reports\ReachabilityReport::Media, 'status'));
    self::assertSame([self::VIDEO, self::VIMEO], $sorted(Reports\ReachabilityReport::Media, 'status', \SortDirection::Descending));
    self::assertSame([self::PAGE, self::VIDEO], $sorted(Reports\ReachabilityReport::Links, 'status'));
    // A fetch of the video's page is the last fetch the Links report shows for the video.
    $fetches->record(TrackedUrl::hash(self::VIDEO), FetchKind::Link, FetchResult::response(200), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    self::assertSame([self::VIDEO, self::PAGE], $sorted(Reports\ReachabilityReport::Links, 'fetched', \SortDirection::Descending));
    self::assertSame([200, 404], \array_column(\array_filter([...$report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter())->entries, ...$report->entries(Reports\ReachabilityReport::Media, new Reports\UrlFilter())->entries], static fn(Reports\UrlEntry $entry): bool => $entry->url === self::VIDEO), 'status'));

    // The redirected filter. The last fetch of the video's page followed no redirect. The page was never fetched, so
    // the page matches neither value, and the export has no number of redirects for the page.
    $redirected = static fn(string $redirected, ?string $status = NULL): array => \array_column($report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter(status: $status, redirected: $redirected))->entries, 'url');
    self::assertSame([], $redirected('yes'));
    self::assertSame([self::VIDEO], $redirected('no'));
    $row = \iterator_to_array($report->export(Reports\ReachabilityReport::Links, new Reports\UrlFilter(search: 'example'))->rows(), FALSE)[0];
    self::assertSame([self::PAGE, NULL, NULL], [$row[0], $row[2], $row[3]]);
    // A fetch of the page that was redirected twice. The final URL is the last redirect.
    $fetches->record(TrackedUrl::hash(self::PAGE), FetchKind::Link, FetchResult::response(200, FetchRedirects::of([FetchRedirect::of('https://example.com/b', 301), FetchRedirect::of('https://example.com/c', 302)])), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    self::assertSame([self::PAGE], $redirected('yes'));
    self::assertSame([self::VIDEO], $redirected('no'));
    // The filter combines with the status filter.
    self::assertSame([self::PAGE], $redirected('yes', '2xx'));
    self::assertSame([], $redirected('yes', '4xx'));
    self::assertSame([], $redirected('no', 'not-fetched'));
    $links = $report->entries(Reports\ReachabilityReport::Links, new Reports\UrlFilter())->entries;
    self::assertSame(['https://example.com/c', NULL], \array_map(static fn(Reports\UrlEntry $entry): ?string => $entry->finalUrl(), $links));
    // The hash of the final URL is the hash of a tracked URL of the final URL.
    self::assertSame([TrackedUrl::hash('https://example.com/c'), NULL], \array_column($links, 'finalUrlHash'));
    self::assertSame([2, 0], \array_map(static fn(Reports\UrlEntry $entry): int => \count($entry->redirects ?? FetchRedirects::none()), $links));
    // The value of the filter ignores case. Any other value selects every URL.
    self::assertSame(['redirected' => 'yes'], Reports\UrlFilter::fromQuery(['redirected' => ' Yes '])->query());
    self::assertSame(['redirected' => 'no'], Reports\UrlFilter::fromQuery(['redirected' => 'no'])->query());
    self::assertFalse(Reports\UrlFilter::fromQuery(['redirected' => 'no'])->isEmpty());
    self::assertNull((new Reports\UrlFilter(redirected: 'maybe'))->redirected);
    self::assertTrue((new Reports\UrlFilter(redirected: 'maybe'))->isEmpty());
    self::assertSame([self::VIDEO, self::VIMEO], $sorted(Reports\ReachabilityReport::Media, 'host', \SortDirection::Descending));
    self::assertSame([self::VIMEO, self::VIDEO], $sorted(Reports\ReachabilityReport::Media, 'provider'));
    // Another column sorts by URL.
    self::assertSame('url', (new Reports\UrlSort('origins'))->field);

    // The status filter offers the status codes the URLs of the report have.
    self::assertSame([404], $report->statuses(Reports\ReachabilityReport::Media));
    // The page links to the video too: the Links report offers the status of the video's page, not of its oEmbed.
    self::assertSame([200], $report->statuses(Reports\ReachabilityReport::Links));

    // The export has every URL that matches, with a row per URL.
    $table = $report->export(Reports\ReachabilityReport::Media, new Reports\UrlFilter(host: 'www.youtube.com'));
    self::assertSame(['URL', 'Status', 'Host', 'Provider', 'Last fetched', 'Revisions', 'Media item'], $table->header());
    $rows = \iterator_to_array($table->rows(), FALSE);
    self::assertCount(1, $rows);
    self::assertSame([self::VIDEO, 404, 'www.youtube.com', 'youtube', \date(\DATE_ATOM, 1767225600), 'Current', 'Keynote'], \array_slice($rows[0], 0, 7));
    self::assertSame('No response', \iterator_to_array($report->export(Reports\ReachabilityReport::Media, new Reports\UrlFilter(host: 'vimeo.com'))->rows(), FALSE)[0][1]);
    // The Links export has the number of redirects of the last fetch, and the final URL.
    $table = $report->export(Reports\ReachabilityReport::Links, new Reports\UrlFilter());
    self::assertSame(['URL', 'Status', 'Redirects', 'Final URL', 'Host', 'Provider', 'Last fetched', 'Revisions', 'Linked from'], $table->header());
    self::assertSame([[self::PAGE, 200, 2, 'https://example.com/c'], [self::VIDEO, 200, 0, NULL]], \array_map(static fn(array $row): array => \array_slice($row, 0, 4), \iterator_to_array($table->rows(), FALSE)));

    // The XLSX export fills the status cell with the colour of the status. CSV writes the status only.
    $file = tempnam(\sys_get_temp_dir(), 'xlsx');
    $stream = fopen($file, 'wb');
    (new Export\Xlsx\XlsxFormat())->write($report->export(Reports\ReachabilityReport::Media, new Reports\UrlFilter()), $stream);
    fclose($stream);
    $sheet = IOFactory::load($file)->getActiveSheet();
    unlink($file);
    self::assertSame('No response', $sheet->getCell('B2')->getValue());
    self::assertSame(Reports\FetchStatus::NoResponse->fill(), $sheet->getStyle('B2')->getFill()->getStartColor()->getRGB());
    self::assertSame(404, $sheet->getCell('B3')->getValue());
    self::assertSame(Reports\FetchStatus::ClientError->fill(), $sheet->getStyle('B3')->getFill()->getStartColor()->getRGB());
  }

  /**
   * Tests the report pages and the export, with the permission of each report.
   */
  public function testPages(): void {
    $this->page('Talks', [self::PAGE]);
    $this->video('Keynote', self::VIDEO);
    $this->sync();

    // Each report has a permission of its own.
    $this->setUpCurrentUser([], ['access reachability links report']);
    self::assertSame(200, $this->request('/admin/reports/reachability')->getStatusCode());
    $response = $this->request('/admin/reports/reachability/links');
    self::assertSame(200, $response->getStatusCode());
    $content = (string) $response->getContent();
    self::assertStringContainsString('reachability-report', $content);
    self::assertStringContainsString(self::PAGE, $content);
    self::assertStringContainsString('Last fetched', $content);
    self::assertStringContainsString('Not fetched', $content);
    self::assertStringContainsString('reachability-status reachability-status--neutral', $content);
    self::assertStringContainsString('name="status"', $content);
    self::assertStringContainsString('4xx Client error', $content);
    // Only the Links report has the redirected filter.
    self::assertStringContainsString('name="redirected"', $content);
    // The text fields and the buttons are the first row of the filter. The lists are the second row, and a list that
    // changes gets the page of the fields of the filter (htmx).
    self::assertSame(1, \preg_match('/<div[^>]*reachability-report-filter__row[^>]*>(.*?)<div([^>]*reachability-report-filter__row[^>]*)>(.*?)<\/form>/s', $content, $rows));
    self::assertStringContainsString('name="host"', $rows[1]);
    self::assertStringContainsString('name="search"', $rows[1]);
    self::assertStringContainsString('value="Filter"', $rows[1]);
    self::assertStringNotContainsString('<select', $rows[1]);
    self::assertStringContainsString('data-hx-get="/admin/reports/reachability/links"', $rows[2]);
    self::assertStringContainsString('data-hx-trigger="change"', $rows[2]);
    self::assertStringContainsString('.reachability-report-filter [name=&quot;host&quot;]', $rows[2]);
    self::assertStringContainsString('name="status"', $rows[3]);
    self::assertStringContainsString('name="redirected"', $rows[3]);
    self::assertStringNotContainsString('type="text"', $rows[3]);
    // Each sortable column links to the page sorted by the column. The Links report has no Host or Provider column.
    foreach (['Status', 'Last fetched'] as $column) {
      self::assertStringContainsString('order=' . \rawurlencode($column), \str_replace('+', '%20', $content));
    }
    foreach (['Host', 'Provider'] as $column) {
      self::assertStringNotContainsString('order=' . \rawurlencode($column), \str_replace('+', '%20', $content));
    }
    // Sorted by URL descending, the URL column links to the ascending order.
    $sorted = (string) $this->request('/admin/reports/reachability/links?order=URL&sort=desc')->getContent();
    self::assertStringContainsString(self::PAGE, $sorted);
    self::assertStringContainsString('sort=asc&amp;order=URL', $sorted);
    self::assertStringNotContainsString('watch?v=dQw4w9WgXcQ', $content);
    self::assertSame(403, $this->request('/admin/reports/reachability/media')->getStatusCode());

    // The filter is in the URL query, and the export has the filter of the page.
    $filtered = (string) $this->request('/admin/reports/reachability/links?host=elsewhere.org')->getContent();
    self::assertStringContainsString('No URL matches the filter.', $filtered);
    // Only the Media report filters by provider.
    self::assertStringNotContainsString('name="provider"', $filtered);
    // A list that changes sends an htmx request with every field of the filter, and with the assets of the page. The
    // response sets the page URL to the URL of the filter. The links of the page keep the order of the table, without
    // the assets of the page and the fields without a value.
    $htmx = $this->request('/admin/reports/reachability/links?host=&search=example&status=not-fetched&order=URL&sort=desc&ajax_page_state%5Blibraries%5D=' . UrlHelper::compressQueryParameter('system/base'), ['HX-Request' => 'true']);
    self::assertSame('/admin/reports/reachability/links?order=URL&sort=desc&search=example&status=not-fetched', $htmx->headers->get('HX-Push-Url'));
    self::assertStringContainsString(self::PAGE, (string) $htmx->getContent());
    self::assertStringNotContainsString('ajax_page_state', (string) $htmx->getContent());
    self::assertStringNotContainsString('host=', (string) $htmx->getContent());
    self::assertStringContainsString('data-hx-get="/admin/reports/reachability/links?order=URL&amp;sort=desc"', (string) $htmx->getContent());
    self::assertFalse($this->request('/admin/reports/reachability/links?search=example')->headers->has('HX-Push-Url'));

    // The Export action has the filter of the page.
    $this->container->get('request_stack')->push(Request::create('/admin/reports/reachability/links', parameters: ['host' => 'elsewhere.org', 'page' => '2']));
    $action = $this->container->get('plugin.manager.menu.local_action')->createInstance('reachability.export:reachability.links.export.csv');
    self::assertInstanceOf(ExportLocalAction::class, $action);
    $options = $action->getOptions(new RouteMatch('reachability.links', new \Symfony\Component\Routing\Route('/admin/reports/reachability/links')));
    self::assertSame(['host' => 'elsewhere.org'], $options['query']);
    // The action link has an id. Only the response to an htmx request replaces the link of the page.
    self::assertSame(['id' => 'reachability-export-csv'], $options['attributes']);
    $this->container->get('request_stack')->pop();
    $this->container->get('request_stack')->push(Request::create('/admin/reports/reachability/links', server: ['HTTP_HX_REQUEST' => 'true']));
    self::assertSame(['id' => 'reachability-export-csv', 'data-hx-swap-oob' => 'true'], $action->getOptions(new RouteMatch('reachability.links', new \Symfony\Component\Routing\Route('/admin/reports/reachability/links')))['attributes']);
    $this->container->get('request_stack')->pop();

    $this->setUpCurrentUser([], ['access reachability media report']);
    self::assertSame(403, $this->request('/admin/reports/reachability/links')->getStatusCode());
    self::assertSame(403, $this->request('/admin/reports/reachability/links/export/csv')->getStatusCode());
    // The Media report filters by the providers of its URLs.
    $media = (string) $this->request('/admin/reports/reachability/media?provider=youtube')->getContent();
    self::assertStringContainsString('name="provider"', $media);
    self::assertStringNotContainsString('name="redirected"', $media);
    self::assertStringContainsString('<option value="youtube" selected="selected">youtube</option>', $media);
    self::assertStringNotContainsString('No URL matches the filter.', $media);
    self::assertStringContainsString('No URL matches the filter.', (string) $this->request('/admin/reports/reachability/media?provider=vimeo')->getContent());
    $export = $this->request('/admin/reports/reachability/media/export/csv');
    self::assertSame(200, $export->getStatusCode());
    self::assertStringStartsWith('text/csv', (string) $export->headers->get('Content-Type'));
    ob_start();
    $export->sendContent();
    $csv = ob_get_clean();
    self::assertStringContainsString(self::VIDEO . ",\"Not fetched\",www.youtube.com,youtube,,Current,Keynote\n", $csv);
    self::assertStringNotContainsString(self::PAGE, $csv);
  }

  /**
   * Tests that a report shows the revision states of a URL for the use of that report.
   *
   * Only a draft links to a video, and a current media item is the same video. The video is future in the Links report
   * and current in the Media report. A URL without origins has the states saved on the URL.
   */
  public function testRevisionsOfUse(): void {
    $page = $this->page('Recordings', [self::VIDEO, self::PAGE]);
    $video = $this->video('Keynote', self::VIDEO);
    $this->sync();
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $hash = TrackedUrl::hash(self::VIDEO);
    $database->update(TrackedUrls::TABLE)->fields(['revisions' => 6])->condition('url_hash', $hash)->execute();
    $database->update(TrackedUrls::ORIGIN_TABLE)->fields(['revisions' => 4])->condition('url_hash', $hash)->condition('origin', 'drupal:entity:node:' . $page->id())->execute();
    $database->update(TrackedUrls::ORIGIN_TABLE)->fields(['revisions' => 2])->condition('url_hash', $hash)->condition('origin', 'drupal:entity:media:' . $video->id())->execute();

    $report = $this->container->get(Reports\UrlReport::class);
    self::assertInstanceOf(Reports\UrlReport::class, $report);
    $urls = static fn(Reports\ReachabilityReport $of, ?string $revision): array => \array_map(
      static fn(Reports\UrlEntry $entry): string => $entry->url . ' ' . \implode('+', $entry->revisions?->values() ?? []),
      $report->entries($of, new Reports\UrlFilter(revision: $revision))->entries,
    );
    self::assertSame([self::PAGE . ' current', self::VIDEO . ' future'], $urls(Reports\ReachabilityReport::Links, NULL));
    self::assertSame([self::VIDEO . ' current'], $urls(Reports\ReachabilityReport::Media, NULL));
    self::assertSame([self::PAGE . ' current'], $urls(Reports\ReachabilityReport::Links, 'current'));
    self::assertSame([self::VIDEO . ' future'], $urls(Reports\ReachabilityReport::Links, 'future'));
    self::assertSame([], $urls(Reports\ReachabilityReport::Media, 'future'));
    self::assertSame(['current', 'future'], $report->revisions(Reports\ReachabilityReport::Links)->values());
    self::assertSame(['current'], $report->revisions(Reports\ReachabilityReport::Media)->values());

    // Without origins, the report shows the states saved on the URL.
    $database->delete(TrackedUrls::ORIGIN_TABLE)->condition('url_hash', $hash)->execute();
    self::assertSame([self::VIDEO . ' current+future'], $urls(Reports\ReachabilityReport::Media, 'future'));
    self::assertSame(['current', 'future'], $report->revisions(Reports\ReachabilityReport::Media)->values());
  }

  /**
   * Tests the Revisions column and filter of a report.
   *
   * The column and the filter are skipped when the URLs can have only one state, and Current counts as a state. The
   * column is also skipped when the filter selects a state. Two or three states show as a stack of badges.
   */
  public function testRevisions(): void {
    $other = 'https://elsewhere.example/';
    $this->page('Talks', [self::PAGE, $other]);
    $this->sync();
    $this->setUpCurrentUser([], ['access reachability links report']);

    // Every URL is current only: no column, no filter.
    $content = (string) $this->request('/admin/reports/reachability/links')->getContent();
    self::assertStringNotContainsString('>Revisions<', $content);
    self::assertStringNotContainsString('name="revision"', $content);

    // The page is in every state. The other URL is only in a draft.
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    foreach ([TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE] as $table) {
      $database->update($table)->fields(['revisions' => 7])->condition('url_hash', TrackedUrl::hash(self::PAGE))->execute();
      $database->update($table)->fields(['revisions' => 4])->condition('url_hash', TrackedUrl::hash($other))->execute();
    }
    $this->config('reachability.settings')->set('revisions', ['past', 'current', 'future'])->save();
    $content = (string) $this->request('/admin/reports/reachability/links')->getContent();
    self::assertStringContainsString('>Revisions<', $content);
    self::assertSame(1, \substr_count($content, 'reachability-revisions-cell--stack'));
    self::assertStringContainsString('data-initial="F"', $content);
    self::assertStringContainsString('title="Past, Current, Future"', $content);
    foreach (['past' => 'Past', 'current' => 'Current', 'future' => 'Future'] as $value => $label) {
      self::assertStringContainsString('<option value="' . $value . '">' . $label . '</option>', $content);
    }

    // With a state selected, the table lists the URLs in that state, without the column.
    $past = (string) $this->request('/admin/reports/reachability/links?revision=past')->getContent();
    self::assertStringContainsString(self::PAGE, $past);
    self::assertStringNotContainsString($other, $past);
    self::assertStringNotContainsString('>Revisions<', $past);
    self::assertStringNotContainsString('reachability-revision ', $past);
    $future = (string) $this->request('/admin/reports/reachability/links?revision=latest')->getContent();
    self::assertStringContainsString(self::PAGE, $future);
    self::assertStringContainsString($other, $future);

    // Only current is recorded, which is one state, so there is no column and no filter.
    $this->config('reachability.settings')->set('revisions', ['current'])->save();
    $content = (string) $this->request('/admin/reports/reachability/links')->getContent();
    self::assertStringNotContainsString('>Revisions<', $content);
    self::assertStringNotContainsString('name="revision"', $content);
  }

  /**
   * Gets the attributes of a panel that make htmx morph the skeleton into the response, as a regular expression.
   *
   * Drupal 12 has htmx 4, which has the morph swap. Drupal 11 has htmx 2, which morphs with the idiomorph extension.
   */
  private static function morphAttributes(): string {
    return \version_compare(\Drupal::VERSION, '12', '<')
      ? 'data-hx-swap="morph:innerHTML ignoreTitle:true" data-hx-ext="morph"'
      : 'data-hx-swap="innerMorph ignoreTitle:true"';
  }

  /**
   * Tests the count of the origins of each URL, and the Used by page its panel loads.
   */
  public function testUsedByPanel(): void {
    FieldStorageConfig::create(['field_name' => 'field_media', 'entity_type' => 'node', 'type' => 'entity_reference', 'settings' => ['target_type' => 'media']])->save();
    FieldConfig::create(['field_name' => 'field_media', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Video'])->save();
    $this->page('Talks', [self::VIDEO]);
    $video = $this->video('Keynote', self::VIDEO);
    Node::create(['type' => 'page', 'title' => 'Embeds', 'field_media' => $video])->save();
    $this->sync();
    $hash = TrackedUrl::hash(self::VIDEO);

    // The Used by table lists only what the user can view.
    $this->setUpCurrentUser([], ['access content', 'access reachability links report']);
    // The origins are a count, a button of the panel under the row, which loads the Used by page of the URL.
    $report = (string) $this->request('/admin/reports/reachability/links')->getContent();
    self::assertStringContainsString('data-reachability-panel-toggle', $report);
    self::assertStringContainsString('aria-label="Linked from: 1"', $report);
    self::assertStringContainsString('aria-controls="reachability-panel-used-by-' . $hash . '"', $report);
    self::assertStringContainsString('data-hx-get="/admin/reports/reachability/links/used-by/' . $hash . '"', $report);
    self::assertStringContainsString('data-hx-select="#reachability-used-by-' . $hash . '"', $report);
    self::assertStringContainsString('reachability-panel-row', $report);
    // The panel opens with a skeleton, from the template of the page, with a row for each of the count. htmx morphs
    // the skeleton into the Used by page.
    self::assertMatchesRegularExpression('#<div data-hx-get="[^"]+/used-by/' . $hash . '"[^>]* ' . self::morphAttributes() . ' data-reachability-panel-template="reachability-panel-template-used-by" data-reachability-panel-rows="1"#', $report);
    self::assertSame(1, \substr_count($report, '<template id="reachability-panel-template-used-by">'));
    // The skeleton has the columns of the Used by table, and a placeholder in place of each value.
    self::assertMatchesRegularExpression('#<template id="reachability-panel-template-used-by">.*class="reachability-used-by reachability-loading" inert aria-hidden="true".*<th>Used by</th>.*<th>Operations</th>.*reachability-skeleton--short.*</template>#s', $report);
    // The cell of the count starts with the graph link of the remote node, and the cell of the URL has no graph link.
    self::assertMatchesRegularExpression('#class="graph-node-link"[^>]*>(?:(?!</a>).)*</a>\s*<button[^>]*aria-label="Linked from: 1"#s', $report);
    self::assertDoesNotMatchRegularExpression('#<td class="reachability-clip">\s*<a href="[^"]*" class="graph-node-link"#', $report);
    // The status and the time of the last fetch are each a button of the history panel.
    self::assertSame(2, \substr_count($report, 'aria-controls="reachability-panel-history-' . $hash . '"'));

    // The Used by page lists what uses the remote node, with the preset of the remote node.
    $response = $this->request('/admin/reports/reachability/links/used-by/' . $hash);
    self::assertSame(200, $response->getStatusCode());
    $content = (string) $response->getContent();
    self::assertStringContainsString('id="reachability-used-by-' . $hash . '" class="reachability-used-by"', $content);
    self::assertStringContainsString('Talks', $content);
    self::assertStringNotContainsString('Nothing uses the URL.', $content);
    // The Links report has no groups.
    self::assertStringNotContainsString('reachability-used-by__', $content);
    self::assertStringNotContainsString('Embeds', $content);
    // A URL that is not a URL of the report has no Used by page of the report. Neither has a hash that is not tracked.
    self::assertSame(404, $this->request('/admin/reports/reachability/links/used-by/' . TrackedUrl::hash(self::PAGE))->getStatusCode());
    self::assertSame(404, $this->request('/admin/reports/reachability/links/used-by/' . \str_repeat('0', 64))->getStatusCode());

    // Each report has a permission of its own. The Media report lists what uses the media item of the URL, not the URL.
    $this->setUpCurrentUser([], ['access content', 'view media', 'access reachability media report']);
    self::assertSame(403, $this->request('/admin/reports/reachability/links/used-by/' . $hash)->getStatusCode());
    // A user without the permission gets the same answer for a hash that is not tracked.
    self::assertSame(403, $this->request('/admin/reports/reachability/links/used-by/' . \str_repeat('0', 64))->getStatusCode());
    // The count of the Media report is what uses the media item: the page that embeds the video.
    // The status is first, and the media item links to its page, in the column after the URL, before the provider.
    $media = (string) $this->request('/admin/reports/reachability/media')->getContent();
    self::assertStringContainsString('aria-label="Used by: 1"', $media);
    self::assertStringContainsString('<th>Media item</th>', $media);
    self::assertStringContainsString('<th>Used by</th>', $media);
    self::assertMatchesRegularExpression('#>Status<.*>URL<.*<th>Media item</th>.*>Provider<.*>Last fetched<.*<th>Used by</th>#s', $media);
    self::assertMatchesRegularExpression('#<a href="' . \preg_quote($video->toUrl()->toString(), '#') . '"[^>]*>Keynote</a>#', $media);
    $response = $this->request('/admin/reports/reachability/media/used-by/' . $hash);
    self::assertSame(200, $response->getStatusCode());
    $content = (string) $response->getContent();
    self::assertStringContainsString('Embeds', $content);
    self::assertStringNotContainsString('Talks', $content);
    // The page that embeds the video is under the row of the media item. The page that links to the video is not a
    // media use.
    self::assertMatchesRegularExpression('#<tr class="reachability-used-by__media-item">(?:(?!</tr>).)*>Keynote</a>.*<tr class="reachability-used-by__nested">(?:(?!</tr>).)*>Embeds</a>#s', $content);
    self::assertStringNotContainsString('Without a media item', $content);
  }

  /**
   * Tests that the routes of a report give the controller objects, not strings.
   *
   * The video is a link and remote media, and the page is a link only. The URL is set only for a hash that the URL
   * table has with the use of the report. A route without the report default is not changed. The export route gets the
   * export format, and a controller gets the filter of the URL query.
   */
  public function testRouteArguments(): void {
    $this->page('Talks', [self::VIDEO, self::PAGE]);
    $this->video('Keynote', self::VIDEO);
    $this->sync();
    $enhancer = $this->container->get(ReportRouteEnhancer::class);
    self::assertInstanceOf(ReportRouteEnhancer::class, $enhancer);
    $request = Request::create('/');
    $hash = TrackedUrl::hash(self::VIDEO);

    foreach (Reports\ReachabilityReport::cases() as $report) {
      $defaults = $enhancer->enhance([ReportRouteEnhancer::REPORT => $report->value, 'hash' => $hash], $request);
      self::assertSame($report, $defaults['report']);
      self::assertInstanceOf(Reports\ReportUrl::class, $defaults['url']);
      self::assertSame($report, $defaults['url']->report);
      self::assertSame($hash, $defaults['url']->hash);
      self::assertSame(self::VIDEO, $defaults['url']->url);
      // The URL has the id of the remote node, which the graph has after the sync.
      self::assertNotNull($defaults['url']->remote);
      self::assertSame($this->container->get(GraphUrls::class)->resolve(self::VIDEO)[1] ?? NULL, $defaults['url']->remote);
      self::assertNotNull($this->default->loadNode($defaults['url']->remote));
    }

    // The page is not remote media, so the Media report has the report and no URL.
    $defaults = $enhancer->enhance([ReportRouteEnhancer::REPORT => 'media', 'hash' => TrackedUrl::hash(self::PAGE)], $request);
    self::assertSame(Reports\ReachabilityReport::Media, $defaults['report']);
    self::assertArrayNotHasKey('url', $defaults);
    // A hash that is not tracked, and a route without a hash, have no URL.
    self::assertArrayNotHasKey('url', $enhancer->enhance([ReportRouteEnhancer::REPORT => 'links', 'hash' => \str_repeat('0', 64)], $request));
    self::assertArrayNotHasKey('url', $enhancer->enhance([ReportRouteEnhancer::REPORT => 'links'], $request));

    // Any other route keeps the defaults, also a route with a `report` or a report key that is not a report.
    foreach ([['hash' => $hash], ['report' => 'links', 'hash' => $hash], [ReportRouteEnhancer::REPORT => 'videos', 'hash' => $hash]] as $defaults) {
      self::assertSame($defaults, $enhancer->enhance($defaults, $request));
    }

    // The Used by route and the History route of each report have the report default, and the router gives the
    // request the objects. The export route has the report, the export format, and no URL.
    $router = $this->container->get('router.no_access_checks');
    foreach (Reports\ReachabilityReport::cases() as $report) {
      foreach (['used-by', 'history'] as $page) {
        $match = $router->match('/admin/reports/reachability/' . $report->value . '/' . $page . '/' . $hash);
        self::assertSame($report, $match['report'], $page);
        self::assertInstanceOf(Reports\ReportUrl::class, $match['url'], $page);
        self::assertSame(self::VIDEO, $match['url']->url, $page);
      }
      $match = $router->match('/admin/reports/reachability/' . $report->value . '/export/csv');
      self::assertSame($report, $match['report']);
      self::assertInstanceOf(Export\Csv\CsvFormat::class, $match['format']);
      self::assertArrayNotHasKey('url', $match);
    }

    // The format converter converts the id of a format that the site has.
    $converter = $this->container->get(Export\FormatConverter::class);
    self::assertInstanceOf(Export\FormatConverter::class, $converter);
    $export = $this->container->get('router.route_provider')->getRouteByName('reachability.links.export');
    self::assertTrue($converter->applies(['type' => Export\FormatConverter::class], 'format', $export));
    self::assertFalse($converter->applies(['type' => 'entity:node'], 'format', $export));
    self::assertInstanceOf(Export\Xlsx\XlsxFormat::class, $converter->convert('xlsx', [], 'format', []));
    self::assertNull($converter->convert('pdf', [], 'format', []));
    self::assertNull($converter->convert(NULL, [], 'format', []));

    // A controller argument of the filter gets the filter of the URL query. Any other argument is not resolved.
    $resolver = $this->container->get(UrlFilterValueResolver::class);
    self::assertInstanceOf(UrlFilterValueResolver::class, $resolver);
    $query = Request::create('/admin/reports/reachability/links', parameters: ['host' => 'elsewhere.org', 'page' => '2']);
    $filters = $resolver->resolve($query, new ArgumentMetadata('filter', Reports\UrlFilter::class, FALSE, TRUE, NULL));
    self::assertCount(1, $filters);
    self::assertSame(['host' => 'elsewhere.org'], $filters[0]->query());
    self::assertSame([], $resolver->resolve($query, new ArgumentMetadata('request', Request::class, FALSE, FALSE, NULL)));

    // A controller argument of the URL of a report gets the URL that the enhancer set. Any other argument is not
    // resolved.
    $resolver = $this->container->get(ReportUrlValueResolver::class);
    self::assertInstanceOf(ReportUrlValueResolver::class, $resolver);
    $argument = new ArgumentMetadata('url', Reports\ReportUrl::class, FALSE, FALSE, NULL);
    $url = $enhancer->enhance([ReportRouteEnhancer::REPORT => 'links', 'hash' => $hash], $request)['url'];
    $withUrl = Request::create('/');
    $withUrl->attributes->set('url', $url);
    self::assertSame([$url], $resolver->resolve($withUrl, $argument));
    self::assertSame([], $resolver->resolve($request, new ArgumentMetadata('request', Request::class, FALSE, FALSE, NULL)));
    // A request without the URL is not found.
    try {
      $resolver->resolve($request, $argument);
      self::fail('A request without the URL of the report must not be resolved.');
    }
    catch (NotFoundHttpException) {
    }
    // With the permission, an unknown hash is not found. Without the permission, every hash is forbidden.
    $this->setUpCurrentUser([], ['access reachability media report']);
    foreach (['used-by', 'history'] as $page) {
      self::assertSame(404, $this->request('/admin/reports/reachability/media/' . $page . '/' . \str_repeat('0', 64))->getStatusCode(), $page);
      self::assertSame(403, $this->request('/admin/reports/reachability/links/' . $page . '/' . \str_repeat('0', 64))->getStatusCode(), $page);
      self::assertSame(403, $this->request('/admin/reports/reachability/links/' . $page . '/' . $hash)->getStatusCode(), $page);
    }

    // The export has the filter of the URL query.
    $this->setUpCurrentUser([], ['access reachability links report']);
    $response = $this->request('/admin/reports/reachability/links/export/csv?host=elsewhere.org');
    self::assertSame(200, $response->getStatusCode());
    ob_start();
    $response->sendContent();
    self::assertStringNotContainsString(self::VIDEO, (string) ob_get_clean());
    self::assertSame(404, $this->request('/admin/reports/reachability/links/export/pdf')->getStatusCode());
  }

  /**
   * Tests the History page of a URL, the Reachability tab of a media item and of a graph node.
   *
   * The video is both a link and remote media. The History page of each report shows the fetches of the report use only.
   * The graph node tab shows each report the user can access.
   */
  public function testHistoryPage(): void {
    $this->page('Talks', [self::VIDEO, self::PAGE]);
    $video = $this->video('Keynote', self::VIDEO);
    $this->sync();
    $hash = TrackedUrl::hash(self::VIDEO);
    $fetches = $this->container->get(Fetches::class);
    // The link fetches: one without a redirect, one with a redirect, and the last with two redirects. The one redirect
    // of the second fetch has no status, as a redirect that was recorded as only the URL has.
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), \DateTimeImmutable::createFromTimestamp(1767222000), 10);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200, FetchRedirects::of([FetchRedirect::of('https://www.youtube.com/one')])), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    $fetches->record($hash, FetchKind::Media, FetchResult::response(404), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(500, FetchRedirects::of([FetchRedirect::of('https://www.youtube.com/a', 301), FetchRedirect::of('https://www.youtube.com/b', 307)])), \DateTimeImmutable::createFromTimestamp(1767229200), 10);

    $this->setUpCurrentUser([], ['access reachability links report']);
    $id = 'reachability-history-links-' . $hash;
    // The time of the last fetch of each row, how long ago, opens the panel of the history of the URL, which loads the
    // compact History page. The report has no History button.
    $report = (string) $this->request('/admin/reports/reachability/links')->getContent();
    self::assertStringContainsString('aria-controls="reachability-panel-history-' . $hash . '"', $report);
    self::assertStringContainsString('id="reachability-panel-history-' . $hash . '"', $report);
    self::assertStringContainsString('data-hx-get="/admin/reports/reachability/links/history/' . $hash . '?compact=1', $report);
    self::assertMatchesRegularExpression('#<time datetime="[^"]+" title="[^"]+">[^<]+ ago</time>#', $report);
    self::assertStringContainsString('data-hx-select="#' . $id . '"', $report);
    self::assertStringNotContainsString('data-dialog-type="modal"', $report);
    self::assertStringNotContainsString('<span class="visually-hidden">History</span>', $report);
    // The panel opens with the skeleton of a compact history: the times of the summary, and one row of the table,
    // which the script repeats for each of the three fetches kept. Only the template has an id.
    self::assertMatchesRegularExpression('#<div data-hx-get="[^"]+/history/' . $hash . '\?compact=1"[^>]* ' . self::morphAttributes() . ' data-reachability-panel-template="reachability-panel-template-history" data-reachability-panel-rows="3" id=#', $report);
    self::assertSame(1, \preg_match('#<template id="reachability-panel-template-history">.*?</template>#s', $report, $template));
    self::assertStringContainsString('reachability-history--compact', $template[0]);
    self::assertStringContainsString('Next fetch (est.)', $template[0]);
    self::assertStringNotContainsString('<dt>Status</dt>', $template[0]);
    self::assertSame(1, \substr_count($template[0], 'reachability-skeleton--status'));
    self::assertSame(1, \substr_count($template[0], ' id="'));
    self::assertStringNotContainsString('data-hx-', $template[0]);
    // The last fetch of the video's page was redirected, so the final URL is under the URL, after the status of the
    // redirect that led to the final URL.
    self::assertMatchesRegularExpression('#<span class="reachability-final-url">\s*<span class="visually-hidden">Redirected to </span>\s*<span class="reachability-redirect-status">307</span> <a href="https://www\.youtube\.com/b"[^>]* title="https://www\.youtube\.com/b"#', $report);
    self::assertSame(1, \substr_count($report, 'reachability-final-url'));

    $response = $this->request('/admin/reports/reachability/links/history/' . $hash);
    self::assertSame(200, $response->getStatusCode());
    $content = (string) $response->getContent();
    self::assertStringContainsString('id="' . $id . '"', $content);
    self::assertStringContainsString('data-hx-trigger="every 5s [this.checkVisibility()]"', $content);
    self::assertStringContainsString('data-hx-select="#' . $id . '"', $content);
    self::assertStringContainsString('reachability-spinner', $content);
    // The summary names the URL, so the page title does not, and a page of one report has no legend title.
    self::assertStringContainsString('<title>History | ', $content);
    self::assertStringNotContainsString('Summary', $content);
    self::assertStringContainsString('reachability-status--success', $content);
    self::assertStringNotContainsString('reachability-status--warning', $content);
    // The Redirects cell of a redirected fetch lists the path of the fetch, one URL per line: the URL fetched, each
    // redirect before the last, and the final URL. The line of a redirect has the status of the redirect after the
    // label. A redirect without a status has no status on the line. A fetch without a redirect has an empty cell.
    self::assertStringContainsString('<th class="reachability-history__redirects">Redirects</th>', $content);
    $line = static fn(string $label, string $url, ?int $status = NULL): string => '<li><span class="reachability-history__redirect-label">' . $label . '</span>' . ($status === NULL ? '' : ' <span class="reachability-history__redirect-status">' . $status . '</span>') . ' <a href="' . \preg_quote($url, '#') . '"[^>]*>' . \preg_quote($url, '#') . '</a></li>';
    $cell = static fn(int $fetched): string => '#<tr id="' . $id . '-' . $fetched . '"[^>]*>(?:(?!</tr>).)*<td class="reachability-history__redirects">\s*';
    self::assertMatchesRegularExpression($cell(1767229200) . '<ul class="reachability-history__path">\s*' . $line('Original', self::VIDEO) . '\s*' . $line('Then', 'https://www.youtube.com/a', 301) . '\s*' . $line('Finally', 'https://www.youtube.com/b', 307) . '\s*</ul>#s', $content);
    self::assertMatchesRegularExpression($cell(1767225600) . '<ul class="reachability-history__path">\s*' . $line('Original', self::VIDEO) . '\s*' . $line('Finally', 'https://www.youtube.com/one') . '\s*</ul>#s', $content);
    self::assertMatchesRegularExpression($cell(1767222000) . '</td>#s', $content);
    // A recorded fetch does not start a fetch: the URL is still due.
    self::assertStringContainsString('Due now', $content);
    self::assertStringContainsString('data-hx-preserve', $content);
    self::assertStringContainsString('tabindex="-1"', $content);
    // The fetches are the latest first, and sort by a column with the header link of the column, in place.
    self::assertLessThan(\strpos($content, $id . '-1767225600'), \strpos($content, $id . '-1767229200'));
    self::assertStringContainsString('aria-sort="descending"', $content);
    self::assertStringContainsString('order=status&amp;sort=asc', $content);
    self::assertStringContainsString('data-hx-target="#' . $id . '"', $content);
    $sorted = (string) $this->request('/admin/reports/reachability/links/history/' . $hash . '?order=status&sort=asc')->getContent();
    self::assertLessThan(\strpos($sorted, $id . '-1767229200'), \strpos($sorted, $id . '-1767225600'));
    self::assertStringContainsString('aria-sort="ascending"', $sorted);
    // The refresh keeps the order.
    self::assertMatchesRegularExpression('#data-hx-get="[^"]*order=status&amp;sort=asc"#', $sorted);
    // The page takes the focus only in a dialog.
    self::assertStringNotContainsString('autofocus', $content);
    $dialog = (string) $this->request('/admin/reports/reachability/links/history/' . $hash . '?_wrapper_format=drupal_modal')->getContent();
    self::assertStringContainsString('autofocus', $dialog);
    // The compact history, as in the panel, leaves out the URL and the status, which the report shows, and keeps the
    // times. The refresh and the sort links keep the history compact.
    $panel = (string) $this->request('/admin/reports/reachability/links/history/' . $hash . '?compact=1')->getContent();
    self::assertStringContainsString('reachability-history--compact', $panel);
    self::assertStringContainsString($id . '-1767229200', $panel);
    // The compact history has the same table, with the path of each redirected fetch and the status of each redirect.
    self::assertSame(2, \substr_count($panel, '<ul class="reachability-history__path">'));
    self::assertMatchesRegularExpression($cell(1767229200) . '<ul class="reachability-history__path">\s*' . $line('Original', self::VIDEO) . '\s*' . $line('Then', 'https://www.youtube.com/a', 301) . '\s*' . $line('Finally', 'https://www.youtube.com/b', 307) . '\s*</ul>#s', $panel);
    self::assertStringNotContainsString('id="' . $id . '-0"', $panel);
    self::assertStringNotContainsString('id="' . $id . '-1"', $panel);
    self::assertStringContainsString('id="' . $id . '-2"', $panel);
    self::assertStringContainsString('Due now', $panel);
    self::assertStringContainsString('reachability-spinner', $panel);
    self::assertMatchesRegularExpression('#data-hx-get="[^"]*order=fetched&amp;sort=desc&amp;compact=1"#', $panel);
    self::assertStringContainsString('order=status&amp;sort=asc&amp;compact=1', $panel);
    self::assertStringContainsString('id="' . $id . '-0"', $content);
    self::assertSame(403, $this->request('/admin/reports/reachability/media/history/' . $hash)->getStatusCode());
    // A URL of another report, or no URL, is not found.
    self::assertSame(404, $this->request('/admin/reports/reachability/links/history/' . \str_repeat('0', 64))->getStatusCode());

    $this->setUpCurrentUser([], ['access reachability media report', 'view media']);
    $content = (string) $this->request('/admin/reports/reachability/media/history/' . $hash)->getContent();
    self::assertStringContainsString('reachability-status--warning', $content);
    self::assertStringNotContainsString('reachability-status--success', $content);
    // A media fetch records no redirects, so the history of the Media report has no Redirects column.
    self::assertStringNotContainsString('reachability-history__redirects', $content);
    self::assertSame(404, $this->request('/admin/reports/reachability/media/history/' . TrackedUrl::hash(self::PAGE))->getStatusCode());

    // The media tab shows the oEmbed fetches.
    $tab = $this->request('/media/' . $video->id() . '/reachability');
    self::assertSame(200, $tab->getStatusCode());
    $content = (string) $tab->getContent();
    self::assertStringContainsString('id="reachability-history-media-' . $hash . '"', $content);
    self::assertStringContainsString('reachability-status--warning', $content);
    // The media item has a Reachability operation, to the tab.
    $operations = $this->container->get('entity_type.manager')->getListBuilder('media')->getOperations($video);
    $operation = $operations['reachability']['url'] ?? NULL;
    self::assertInstanceOf(Url::class, $operation);
    self::assertSame('/media/' . $video->id() . '/reachability', $operation->toString());

    // The next fetch is one fetch interval after the last fetch started, and never when fetches are disabled.
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $started = \time();
    $database->update(Fetches::STATE_TABLE)->fields(['started' => $started])->execute();
    $dateFormatter = $this->container->get('date.formatter');
    self::assertInstanceOf(DateFormatterInterface::class, $dateFormatter);
    // The relative time drifts while the page renders, so the test checks the date of the next fetch.
    $next = $dateFormatter->format($started + 86400, 'custom', \DATE_ATOM);
    self::assertStringContainsString('datetime="' . $next . '"', (string) $this->request('/media/' . $video->id() . '/reachability')->getContent());
    $this->config('reachability.settings')->set('fetch-interval', 0)->save();
    self::assertStringContainsString('Never, fetches disabled', (string) $this->request('/media/' . $video->id() . '/reachability')->getContent());

    // The graph node tab shows the report the user can access, or each report with a heading.
    $node = $this->container->get(GraphUrls::class)->resolve(self::VIDEO)[1] ?? NULL;
    self::assertNotNull($node);
    $content = (string) $this->request('/admin/graph/' . $node->value . '/reachability')->getContent();
    self::assertStringContainsString('id="reachability-history-media-' . $hash . '"', $content);
    self::assertStringNotContainsString('id="reachability-history-links-' . $hash . '"', $content);
    $this->setUpCurrentUser([], ['access reachability media report', 'access reachability links report']);
    $content = (string) $this->request('/admin/graph/' . $node->value . '/reachability')->getContent();
    self::assertStringContainsString('id="reachability-history-media-' . $hash . '"', $content);
    self::assertStringContainsString('id="reachability-history-links-' . $hash . '"', $content);
    // Each section has the report label as the legend of the summary.
    self::assertMatchesRegularExpression('#<legend[^>]*>\s*<span[^>]*>Links</span>#', $content);
    self::assertMatchesRegularExpression('#<legend[^>]*>\s*<span[^>]*>Media</span>#', $content);
    $this->setUpCurrentUser([], ['access reachability links report']);
    self::assertSame(403, $this->request('/media/' . $video->id() . '/reachability')->getStatusCode());
    self::assertArrayNotHasKey('reachability', $this->container->get('entity_type.manager')->getListBuilder('media')->getOperations($video));

    $tasks = $this->container->get('plugin.manager.menu.local_task');
    self::assertTrue($tasks->hasDefinition('reachability.history:' . HistoryRoutes::MEDIA));
    $definition = $tasks->getDefinition('reachability.history:' . HistoryRoutes::MEDIA);
    self::assertIsArray($definition);
    self::assertSame(55, $definition['weight'] ?? NULL);
    self::assertTrue($tasks->hasDefinition('reachability.history:' . HistoryRoutes::GRAPH_NODE));
  }

  /**
   * Tests the status of the last fetch of the URL in the label of each Reachability tab.
   *
   * The label shows an icon of the class of the status, the status as text, or nothing, as the settings choose. The
   * status of a graph node is the latest fetch of the reports the user can access.
   */
  public function testTabStatus(): void {
    $this->page('Talks', [self::VIDEO, self::PAGE]);
    $video = $this->video('Keynote', self::VIDEO);
    $this->sync();
    $hash = TrackedUrl::hash(self::VIDEO);
    $fetches = $this->container->get(Fetches::class);
    $fetches->record($hash, FetchKind::Media, FetchResult::response(404), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), \DateTimeImmutable::createFromTimestamp(1767229200), 10);
    $graphUrls = $this->container->get(GraphUrls::class);
    $node = $graphUrls->resolve(self::VIDEO)[1] ?? NULL;
    $page = $graphUrls->resolve(self::PAGE)[1] ?? NULL;
    self::assertNotNull($node);
    self::assertNotNull($page);
    self::assertSame(ReachabilityTabStatus::Icon, $this->container->get(ReachabilitySettings::class)->tabStatus());

    $this->setUpCurrentUser([], ['access reachability media report']);
    $tab = $this->tab(HistoryRoutes::MEDIA, ['media' => $video]);
    self::assertSame('Reachability <span class="reachability-tab-status reachability-tab-status--warning" title="Last fetch: 404"><span class="visually-hidden">Last fetch: 404</span></span>', (string) $tab->getTitle());
    self::assertSame(0, $tab->getCacheMaxAge());
    self::assertContains('config:reachability.settings', $tab->getCacheTags());
    // The graph node shows the media fetch, the only report the user can access.
    self::assertStringContainsString('reachability-tab-status--warning', (string) $this->tab(HistoryRoutes::GRAPH_NODE, ['subject' => $this->loadNode($node)])->getTitle());

    // With both reports, the graph node shows the latest fetch: the link.
    $this->setUpCurrentUser([], ['access reachability media report', 'access reachability links report']);
    self::assertStringContainsString('reachability-tab-status--success', (string) $this->tab(HistoryRoutes::GRAPH_NODE, ['subject' => $this->loadNode($node)])->getTitle());
    // A URL not fetched yet.
    self::assertStringContainsString('reachability-tab-status--neutral" title="Last fetch: Not fetched"', (string) $this->tab(HistoryRoutes::GRAPH_NODE, ['subject' => $this->loadNode($page)])->getTitle());
    // A page without a URL has no status.
    $plain = $this->tab(HistoryRoutes::GRAPH_NODE, []);
    self::assertSame('Reachability', (string) $plain->getTitle());
    self::assertNotSame(0, $plain->getCacheMaxAge());

    $this->config('reachability.settings')->set('tab-status', ReachabilityTabStatus::Text->value)->save();
    self::assertSame('Reachability (404)', (string) $this->tab(HistoryRoutes::MEDIA, ['media' => $video])->getTitle());
    self::assertSame('Reachability (Not fetched)', (string) $this->tab(HistoryRoutes::GRAPH_NODE, ['subject' => $this->loadNode($page)])->getTitle());

    $this->config('reachability.settings')->set('tab-status', ReachabilityTabStatus::Off->value)->save();
    $off = $this->tab(HistoryRoutes::MEDIA, ['media' => $video]);
    self::assertSame('Reachability', (string) $off->getTitle());
    self::assertNotSame(0, $off->getCacheMaxAge());
    $this->assertConfigSchemaByName('reachability.settings');

    // Each Reachability tab is a ReachabilityLocalTask.
    $tasks = $this->container->get('plugin.manager.menu.local_task');
    self::assertInstanceOf(ReachabilityLocalTask::class, $tasks->createInstance('reachability.history:' . HistoryRoutes::MEDIA));
    self::assertInstanceOf(ReachabilityLocalTask::class, $tasks->createInstance('reachability.history:' . HistoryRoutes::GRAPH_NODE));

    // The styles of the icon are attached to the Reachability tabs only when the settings show an icon.
    $hook = new TabStatus($this->container->get(ReachabilitySettings::class));
    $id = 'reachability.history:' . HistoryRoutes::MEDIA;
    $data = self::tabs($id);
    $cacheability = new CacheableMetadata();
    $hook->menuLocalTasksAlter($data, HistoryRoutes::MEDIA, $cacheability);
    self::assertArrayNotHasKey('#attached', $data['tabs'][0][$id] ?? []);
    self::assertContains('config:reachability.settings', $cacheability->getCacheTags());
    $this->config('reachability.settings')->set('tab-status', ReachabilityTabStatus::Icon->value)->save();
    $hook->menuLocalTasksAlter($data, HistoryRoutes::MEDIA, $cacheability);
    self::assertSame(['reachability/tab-status'], $data['tabs'][0][$id]['#attached']['library'] ?? NULL);
  }

  /**
   * Tests the Reachability tab of an entity.
   */
  public function testEntityTab(): void {
    FieldStorageConfig::create(['field_name' => 'field_media', 'entity_type' => 'node', 'type' => 'entity_reference', 'settings' => ['target_type' => 'media']])->save();
    FieldConfig::create(['field_name' => 'field_media', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Video'])->save();
    $page = $this->page('Talks', [self::VIDEO, self::PAGE]);
    $video = $this->video('Keynote', self::VIDEO);
    $embeds = Node::create(['type' => 'page', 'title' => 'Embeds', 'field_media' => $video]);
    $embeds->save();
    $this->sync();
    $hash = TrackedUrl::hash(self::VIDEO);
    $fetches = $this->container->get(Fetches::class);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200, FetchRedirects::of([FetchRedirect::of('https://www.youtube.com/final', 301)])), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    $fetches->record($hash, FetchKind::Media, FetchResult::response(404), \DateTimeImmutable::createFromTimestamp(1767225600), 10);

    $this->setUpCurrentUser([], ['access content', 'access reachability links report']);
    $response = $this->request('/node/' . $page->id() . '/reachability');
    self::assertSame(200, $response->getStatusCode());
    $content = (string) $response->getContent();
    self::assertStringContainsString('<title>Reachability of Talks | ', $content);
    self::assertStringNotContainsString('<th>Report</th>', $content);
    self::assertStringContainsString('href="' . self::VIDEO . '"', $content);
    self::assertStringContainsString('href="' . self::PAGE . '"', $content);
    // The page links to the video, so the status is of the link fetch, not of the oEmbed fetch. The link fetch was
    // redirected, so the final URL is under the URL.
    self::assertStringContainsString('reachability-status--success', $content);
    self::assertMatchesRegularExpression('#class="reachability-final-url">\s*<span class="visually-hidden">Redirected to </span>\s*<span class="reachability-redirect-status">301</span> <a href="https://www\.youtube\.com/final"#', $content);
    self::assertStringNotContainsString('reachability-status--warning', $content);
    self::assertStringContainsString('reachability-status--neutral', $content);
    self::assertStringContainsString('/admin/reports/reachability/links/history/' . $hash, $content);
    self::assertStringContainsString('/admin/reports/reachability/links/history/' . TrackedUrl::hash(self::PAGE), $content);
    self::assertStringNotContainsString('/admin/reports/reachability/media/history/', $content);
    // The path is the field of the link, as on the Graph tab.
    self::assertStringContainsString('graph-path', $content);

    // The page has a Reachability operation, to the tab.
    $operations = $this->container->get('entity_type.manager')->getListBuilder('node')->getOperations($page);
    $operation = $operations['reachability']['url'] ?? NULL;
    self::assertInstanceOf(Url::class, $operation);
    self::assertSame('/node/' . $page->id() . '/reachability', $operation->toString());

    // The label of the tab shows the worst status of the last fetches: the page URL, not fetched yet, then a 404.
    $tabId = EntityTabs::ID_PREFIX . 'node';
    $tab = $this->tab('entity.node.canonical', ['node' => $page], $tabId);
    self::assertSame('Reachability <span class="reachability-tab-status reachability-tab-status--neutral" title="Worst last fetch: Not fetched"><span class="visually-hidden">Worst last fetch: Not fetched</span></span>', (string) $tab->getTitle());
    self::assertSame(0, $tab->getCacheMaxAge());
    $fetches->record(TrackedUrl::hash(self::PAGE), FetchKind::Link, FetchResult::response(404), \DateTimeImmutable::createFromTimestamp(1767225600), 10);
    self::assertStringContainsString('reachability-tab-status--warning" title="Worst last fetch: 404"', (string) $this->tab('entity.node.canonical', ['node' => $page], $tabId)->getTitle());
    $this->config('reachability.settings')->set('tab-status', ReachabilityTabStatus::Text->value)->save();
    self::assertSame('Reachability (404)', (string) $this->tab('entity.node.canonical', ['node' => $page], $tabId)->getTitle());
    $this->config('reachability.settings')->set('tab-status', ReachabilityTabStatus::Icon->value)->save();

    // A URL that no sync has found yet is not tracked, and has no history or status. The page is saved while the
    // URLs of changed content are not synced.
    $this->config('reachability.settings')->set('sync-after-changes', FALSE)->save();
    $later = $this->page('Later', ['https://example.com/new']);
    $content = (string) $this->request('/node/' . $later->id() . '/reachability')->getContent();
    self::assertStringContainsString('href="https://example.com/new"', $content);
    self::assertStringContainsString('Not tracked yet', $content);
    self::assertStringNotContainsString('/history/', $content);
    self::assertSame('Reachability', (string) $this->tab('entity.node.canonical', ['node' => $later], $tabId)->getTitle());

    // The styles of the icon are attached to the tab of an entity too.
    $data = self::tabs($tabId);
    $cacheability = new CacheableMetadata();
    (new TabStatus($this->container->get(ReachabilitySettings::class)))->menuLocalTasksAlter($data, 'entity.node.canonical', $cacheability);
    self::assertSame(['reachability/tab-status'], $data['tabs'][0][$tabId]['#attached']['library'] ?? NULL);

    // The page uses no URL as remote media.
    $this->setUpCurrentUser([], ['access content', 'view media', 'access reachability media report']);
    $content = (string) $this->request('/node/' . $page->id() . '/reachability')->getContent();
    self::assertStringContainsString('No links to other sites.', $content);

    // A media item the page references is listed by the Uses search, which does not pass the media item, so the URL of
    // the media item is one reference further: the oEmbed fetch, with the media item in the path.
    $content = (string) $this->request('/node/' . $embeds->id() . '/reachability')->getContent();
    self::assertStringContainsString('href="' . self::VIDEO . '"', $content);
    self::assertStringContainsString('reachability-status--warning', $content);
    self::assertStringContainsString('/admin/reports/reachability/media/history/' . $hash, $content);
    self::assertStringContainsString('Keynote', $content);

    // The tab needs the permission of a report, and view access to the entity.
    $this->setUpCurrentUser([], ['access content']);
    self::assertSame(403, $this->request('/node/' . $page->id() . '/reachability')->getStatusCode());
    $this->setUpCurrentUser([], ['access reachability links report']);
    self::assertSame(403, $this->request('/node/' . $page->id() . '/reachability')->getStatusCode());

    // The tab is beside the Graph tab of a page, and a media item has the tab of the media item instead.
    $routes = $this->container->get('router.route_provider');
    self::assertSame('/node/{node}/reachability', $routes->getRouteByName(HistoryRoutes::entityRoute('node'))->getPath());
    self::assertSame([], $routes->getRoutesByNames([HistoryRoutes::entityRoute('file')]));
    self::assertSame(Reports\Controller\MediaHistoryController::class, $routes->getRouteByName(HistoryRoutes::MEDIA)->getDefault('_controller'));
    $tasks = $this->container->get('plugin.manager.menu.local_task');
    $definition = $tasks->getDefinition(EntityTabs::ID_PREFIX . 'node');
    self::assertIsArray($definition);
    self::assertSame(HistoryRoutes::entityRoute('node'), $definition['route_name'] ?? NULL);
    self::assertSame('entity.node.canonical', $definition['base_route'] ?? NULL);
    self::assertSame(55, $definition['weight'] ?? NULL);
    self::assertFalse($tasks->hasDefinition(EntityTabs::ID_PREFIX . 'media'));
    self::assertInstanceOf(ReachabilityLocalTask::class, $tasks->createInstance(EntityTabs::ID_PREFIX . 'node'));

    // A config entity has the tab on the edit form, as the Graph tab is, for who can edit the entity.
    self::assertSame('/admin/structure/types/manage/{node_type}/reachability', $routes->getRouteByName(HistoryRoutes::entityRoute('node_type'))->getPath());
    $definition = $tasks->getDefinition(EntityTabs::ID_PREFIX . 'node_type');
    self::assertIsArray($definition);
    self::assertSame('entity.node_type.edit_form', $definition['base_route'] ?? NULL);
    $this->setUpCurrentUser([], ['administer content types', 'access reachability links report']);
    $response = $this->request('/admin/structure/types/manage/page/reachability');
    self::assertSame(200, $response->getStatusCode());
    self::assertStringContainsString('No links to other sites.', (string) $response->getContent());
    $this->setUpCurrentUser([], ['access content', 'access reachability links report']);
    self::assertSame(403, $this->request('/admin/structure/types/manage/page/reachability')->getStatusCode());
  }

  /**
   * Tests that the pages work when the graph cannot be read.
   *
   * The URL table is synced, and then the graph is dropped, so the graph has no schema. The reports read the URL table,
   * and the count of the Media report is the count of the media items. The Used by page and the Reachability tab of an
   * entity show a message. The page of a node of the graph is not found. The label of the tab of an entity has no
   * status. Each failed read of the graph is logged.
   */
  public function testUnreadableGraph(): void {
    $page = $this->page('Talks', [self::VIDEO]);
    $this->video('Keynote', self::VIDEO);
    $this->sync();
    $hash = TrackedUrl::hash(self::VIDEO);
    $remote = $this->container->get(GraphUrls::class)->resolve(self::VIDEO)[1] ?? NULL;
    self::assertInstanceOf(NodeId::class, $remote);
    $this->default->drop();

    $this->setUpCurrentUser([], ['access content', 'view media', 'access reachability links report', 'access reachability media report']);
    $log = new RecordingLogger();
    $this->container->get('logger.channel.reachability')->addLogger($log);
    $unreadable = 'The graph cannot be read. The error is in the log. If the graph was never built, build the graph with <code>dr graph:seed</code>.';
    $links = $this->request('/admin/reports/reachability/links');
    self::assertSame(200, $links->getStatusCode());
    self::assertStringContainsString('href="' . self::VIDEO . '"', (string) $links->getContent());
    $media = $this->request('/admin/reports/reachability/media');
    self::assertSame(200, $media->getStatusCode());
    self::assertStringContainsString('aria-label="Used by: 1"', (string) $media->getContent());
    foreach (['links', 'media'] as $report) {
      $usedBy = $this->request('/admin/reports/reachability/' . $report . '/used-by/' . $hash);
      self::assertSame(200, $usedBy->getStatusCode(), $report);
      self::assertStringContainsString($unreadable, (string) $usedBy->getContent(), $report);
    }
    $tab = $this->request('/node/' . $page->id() . '/reachability');
    self::assertSame(200, $tab->getStatusCode());
    self::assertStringContainsString($unreadable, (string) $tab->getContent());
    self::assertSame(404, $this->request('/admin/graph/' . $remote->value . '/reachability')->getStatusCode());
    self::assertSame('Reachability', (string) $this->tab('entity.node.canonical', ['node' => $page], EntityTabs::ID_PREFIX . 'node')->getTitle());

    self::assertSame([
      'The Media report could not read the graph: @message',
      'The Used by page of @url could not read the graph: @message',
      'The Used by page of @url could not read the graph: @message',
      'The Reachability tab of @node could not read the graph: @message',
      'The status of the Reachability tab of @node could not be read: @message',
    ], \array_column($log->records, 1));
  }

  /**
   * Tests reading the enabled reports from the settings.
   */
  public function testEnabledBySettings(): void {
    $this->assertConfigSchemaByName('reachability.settings');
    self::assertSame(['links' => NULL, 'media' => NULL], $this->config('reachability.settings')->get('reports'));
    self::assertSame(['links', 'media'], Reports\ReachabilityReport::enabledBySettings(FALSE));
    self::assertSame(['links', 'media'], Reports\ReachabilityReport::enabledBySettings(['reports' => ['links' => NULL, 'media' => TRUE]]));
    self::assertSame(['media'], Reports\ReachabilityReport::enabledBySettings(['reports' => ['links' => FALSE]]));
    self::assertSame(Reports\ReachabilityReport::cases(), $this->container->get(Reports\EnabledReports::class)->all());
    foreach (Reports\ReachabilityReport::cases() as $report) {
      self::assertTrue($this->present($report), $report->value);
    }
  }

  /**
   * Tests disabling reports with the settings form.
   *
   * A disabled report has no controller, route, export route, menu link or tab. With every report disabled, the
   * Reachability page has no route or menu link. Enabling a report adds each back.
   */
  public function testDisabled(): void {
    $form = $this->container->get('form_builder')->getForm(ReachabilitySettingsForm::class);
    foreach (Reports\ReachabilityReport::cases() as $report) {
      self::assertSame('checkbox', $form['reports'][$report->value]['#type']);
      self::assertTrue($form['reports'][$report->value]['#default_value']);
    }

    $form_state = (new FormState())->setValues([
      'graph' => '',
      'sync-interval' => 86400,
      // An unchecked checkbox, submitted programmatically, is NULL.
      'reports' => ['links' => 1, 'media' => NULL],
    ]);
    $this->container->get('form_builder')->submitForm(ReachabilitySettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertSame(['links' => TRUE, 'media' => FALSE], $this->config('reachability.settings')->get('reports'));
    $this->assertConfigSchemaByName('reachability.settings');
    self::assertTrue($this->present(Reports\ReachabilityReport::Links));
    self::assertFalse($this->present(Reports\ReachabilityReport::Media));
    self::assertTrue($this->overview());

    $this->config('reachability.settings')->set('reports.links', FALSE)->save();
    self::assertFalse($this->present(Reports\ReachabilityReport::Links));
    self::assertFalse($this->overview());

    $this->config('reachability.settings')->set('reports.media', NULL)->save();
    self::assertTrue($this->present(Reports\ReachabilityReport::Media));
    self::assertTrue($this->overview());
  }

  /**
   * Checks whether a report has a controller, a route, an export route, a menu link and a tab.
   *
   * A report has all of these or none.
   *
   * @phpstan-impure
   */
  private function present(Reports\ReachabilityReport $report): bool {
    $registered = $this->container->has($report->controller());
    $routes = $this->container->get('router.route_provider');
    self::assertSame($registered, $routes->getRoutesByNames([$report->route()]) !== [], $report->value . ': routed');
    self::assertSame($registered, $routes->getRoutesByNames([$report->route() . Export\ExportRoutes::ROUTE_SUFFIX]) !== [], $report->value . ': exported');
    self::assertSame($registered, $routes->getRoutesByNames([HistoryRoutes::route($report)]) !== [], $report->value . ': fetches');
    self::assertSame($registered, $this->container->get('plugin.manager.menu.link')->hasDefinition($report->route()), $report->value . ': linked');
    self::assertSame($registered, $this->container->get('plugin.manager.menu.local_task')->hasDefinition($report->route()), $report->value . ': tabbed');
    self::assertSame($registered, $this->container->get(Reports\EnabledReports::class)->has($report), $report->value . ': enabled');

    return $registered;
  }

  /**
   * Checks whether the Reachability page has a route and a menu link.
   *
   * @phpstan-impure
   */
  private function overview(): bool {
    $routed = $this->container->get('router.route_provider')->getRoutesByNames([ReportRoutes::OVERVIEW]) !== [];
    self::assertSame($routed, $this->container->get('plugin.manager.menu.link')->hasDefinition(ReportRoutes::OVERVIEW));

    return $routed;
  }

  /**
   * Creates a Reachability tab on a page of the route, with the route parameters.
   *
   * @phpstan-param array<string, mixed> $parameters
   */
  private function tab(string $route, array $parameters, ?string $pluginId = NULL): ReachabilityLocalTask {
    return new ReachabilityLocalTask(
      [],
      $pluginId ?? 'reachability.history:' . $route,
      ['title' => 'Reachability', 'route_name' => $route],
      new RouteMatch($route, $this->container->get('router.route_provider')->getRouteByName($route), $parameters),
      $this->container->get(Reports\UrlHistories::class),
      $this->container->get(Reports\EnabledReports::class),
      $this->container->get('current_user'),
      $this->container->get(ReachabilitySettings::class),
      $this->container->get(Reports\EntityUrls::class),
      $this->container->get(GraphPresets::class),
      $this->container->get('logger.channel.reachability'),
    );
  }

  /**
   * Loads a graph node, as the route of a graph node page converts the node id.
   */
  private function loadNode(NodeId $id): GraphNodeInterface {
    $converter = $this->container->get(GraphNodeConverter::class);
    self::assertInstanceOf(GraphNodeConverter::class, $converter);
    $node = $converter->convert($id->value, [], 'subject', []);
    self::assertNotNull($node);

    return $node;
  }

  /**
   * Builds the tabs of a page with one tab, as hook_menu_local_tasks_alter() gets them.
   *
   * @return array{tabs: array<int, array<string, array{'#attached'?: array{library?: list<string>}}>>}
   *   The tabs, keyed by level and plugin id.
   */
  private static function tabs(string $id): array {
    return ['tabs' => [0 => [$id => []]]];
  }

  /**
   * Handles a request to a path, as the current user.
   *
   * @phpstan-param array<string, string> $headers
   */
  private function request(string $path, array $headers = []): Response {
    $kernel = $this->container->get('http_kernel');
    self::assertInstanceOf(HttpKernelInterface::class, $kernel);
    $request = Request::create($path);
    $request->headers->add($headers);

    return $kernel->handle($request);
  }

  /**
   * Creates a page with links.
   *
   * @phpstan-param list<string> $links
   */
  private function page(string $title, array $links): NodeInterface {
    $page = Node::create(['type' => 'page', 'title' => $title, 'field_link' => \array_map(static fn(string $uri): array => ['uri' => $uri], $links)]);
    $page->save();

    return $page;
  }

  /**
   * Creates a remote video media item.
   */
  private function video(string $name, string $url): MediaInterface {
    $media = Media::create(['bundle' => 'remote_video', 'name' => $name, $this->sourceField => $url]);
    $media->save();

    return $media;
  }

  /**
   * Gets the uses of each URL in the URL table.
   *
   * @return array<string, array{link: bool, media: bool}>
   *   The uses, keyed by URL, in URL order.
   *
   * @phpstan-impure
   */
  private function uses(): array {
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $uses = [];
    foreach ($database->select(TrackedUrls::TABLE, 'u')->fields('u', ['url', 'link', 'media'])->orderBy('url')->execute() ?? [] as $row) {
      $row = (array) $row;
      $uses[(string) $row['url']] = ['link' => (bool) $row['link'], 'media' => (bool) $row['media']];
    }

    return $uses;
  }

  /**
   * Gets the uses of each origin of a URL in the origin table.
   *
   * @return array<string, array{link: bool, media: bool}>
   *   The uses, keyed by origin, in origin order.
   *
   * @phpstan-impure
   */
  private function originUses(string $url): array {
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $uses = [];
    foreach ($database->select(TrackedUrls::ORIGIN_TABLE, 'o')->fields('o', ['origin', 'link', 'media'])->condition('url_hash', TrackedUrl::hash($url))->orderBy('origin')->execute() ?? [] as $row) {
      $row = (array) $row;
      $uses[(string) $row['origin']] = ['link' => (bool) $row['link'], 'media' => (bool) $row['media']];
    }

    return $uses;
  }

  /**
   * Syncs the URL table with the graph.
   */
  private function sync(): UrlSyncResult {
    $result = $this->container->get(UrlSync::class)->sync();
    self::assertNotNull($result);

    return $result;
  }

}

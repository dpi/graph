<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\AuditedRevisions;
use Drupal\auditfiles\AuditfilesServiceProvider;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\FileInterface;
use Drupal\filter\Entity\FilterFormat;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Report\BrokenReferences;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphSources;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Tests that the reports count a reference only in the revision states of the settings.
 *
 * The site of createRevisedSite() has a reference of each kind in each state:
 * - Current: the one revision of "Current page" contains the reference.
 * - Past: only the first revision of "Revised page" contains the reference.
 * - Future: only a draft of "Drafted page", newer than the default revision, contains the reference.
 *
 * The kinds are a file in a file field, a media item in a reference field, a deleted media item in a reference field,
 * and a link in text to a file that is not on disk. The media item "Revised media" has one file in the first revision
 * and another file in the current revision.
 */
#[Attributes\CoversClass(AuditedRevisions::class)]
#[Attributes\CoversClass(MediaFileMap::class)]
#[Attributes\CoversClass(Reports\FileReferrers::class)]
#[Attributes\CoversClass(Reports\FileReports::class)]
#[Attributes\CoversClass(Reports\FilesOutsideMedia\FilesOutsideMedia::class)]
#[Attributes\CoversClass(Reports\MissingFiles\MissingFiles::class)]
#[Attributes\CoversClass(Reports\MissingMedia\MissingMedia::class)]
#[Attributes\CoversClass(Reports\ReferencedNotUsed\ReferencedNotUsed::class)]
#[Attributes\CoversClass(Reports\UnusedMedia\UnusedMedia::class)]
#[Attributes\CoversClass(Reports\UsedNotReferenced\UsedNotReferenced::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class RevisionStatesTest extends MediaReportTestBase {

  /**
   * The settings of the counted states, by a name of the states.
   */
  private const STATES = [
    'current' => ['current'],
    'current and future' => ['current', 'future'],
    'past and current' => ['past', 'current'],
    'every state' => ['past', 'current', 'future'],
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
    // The audited graph has the file usage source, so the usage reports are available.
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->setSources([...$this->container->get(GraphSources::class)->own(), FileUsageSource::NAME])->save();
    $this->config('auditfiles.settings')->set('graph', 'site')->save();
  }

  /**
   * Tests that the reports count the current and future states until the settings choose other states.
   *
   * The current state is always counted, and a state that is not a revision state is skipped.
   */
  public function testSettings(): void {
    self::assertSame(['current', 'future'], $this->auditedRevisions()->states()->values());
    self::assertFalse($this->auditedRevisions()->all());

    $this->config('auditfiles.settings')->set('revisions', ['past', 'nonsense'])->save();
    self::assertSame(['past', 'current'], $this->auditedRevisions()->states()->values());

    $this->config('auditfiles.settings')->set('revisions', [])->save();
    self::assertSame(['current'], $this->auditedRevisions()->states()->values());
    self::assertEquals([Bridge\Revision\Perspective::of(Bridge\Revision\RevisionState::Current)], $this->auditedRevisions()->perspectives());

    $this->config('auditfiles.settings')->set('revisions', self::STATES['every state'])->save();
    self::assertTrue($this->auditedRevisions()->all());
    self::assertSame([NULL], $this->auditedRevisions()->perspectives(), 'One search of every edge');

    $this->config('auditfiles.settings')->clear('revisions')->save();
    self::assertSame(['current', 'future'], $this->auditedRevisions()->states()->values(), 'Missing: current and future');
  }

  /**
   * Tests that a reference of the edge `references` counts in the states that the entry names.
   *
   * An entry counts when one of the states that the entry names is counted. Every entry counts when every state is
   * counted.
   */
  public function testCountsReference(): void {
    $counted = fn (string $revisions): bool => $this->auditedRevisions()->countsReference('reference:field_media_file:en:' . $revisions);
    $expected = [
      'current' => ['current' => TRUE, 'current+future' => TRUE, 'future' => FALSE, 'past' => FALSE, 'past+future' => FALSE, 'none' => FALSE],
      'current and future' => ['current' => TRUE, 'current+future' => TRUE, 'future' => TRUE, 'past' => FALSE, 'past+future' => TRUE, 'none' => FALSE],
      'past and current' => ['current' => TRUE, 'current+future' => TRUE, 'future' => FALSE, 'past' => TRUE, 'past+future' => TRUE, 'none' => FALSE],
      'every state' => ['current' => TRUE, 'current+future' => TRUE, 'future' => TRUE, 'past' => TRUE, 'past+future' => TRUE, 'none' => TRUE],
    ];
    foreach (self::STATES as $name => $states) {
      $this->config('auditfiles.settings')->set('revisions', $states)->save();
      foreach ($expected[$name] as $revisions => $counts) {
        self::assertSame($counts, $counted($revisions), $name . ': ' . $revisions);
      }
    }
  }

  /**
   * Tests that the usage reports count a reference to a file only in the counted states.
   *
   * Drupal records usage of each file in a file field, in every revision. So a file that only a past revision or a
   * draft references has stale usage until the state is counted. Without the usage, the same file is untracked only
   * when the state is counted, with the page as the referrer.
   */
  public function testUsageReports(): void {
    $files = $this->createRevisedSite();
    $this->buildGraph();

    $stale = fn (): array => $this->uris($this->staleUsage()->entries());
    $this->assertByStates([
      'current' => ['public://draft.pdf', 'public://old-source.pdf', 'public://past.pdf'],
      'current and future' => ['public://old-source.pdf', 'public://past.pdf'],
      'past and current' => ['public://draft.pdf'],
      'every state' => [],
    ], $stale);

    // The count of the references in content, on the File audit page, has only the counted references.
    $references = [];
    foreach (self::STATES as $name => $states) {
      $this->config('auditfiles.settings')->set('revisions', $states)->save();
      $references[$name] = $this->fileReports()->counts()['references'];
    }
    // Past only: the file field of the page, the source field of the media item, and the link in text.
    self::assertSame(3, $references['every state'] - $references['current and future']);
    // Future only: the file field of the page, and the link in text.
    self::assertSame(2, $references['every state'] - $references['past and current']);
    self::assertSame(5, $references['every state'] - $references['current']);

    // Without the usage that the file field recorded, each file is untracked in the states that reference the file.
    $this->container->get('database')->delete('file_usage')
      ->condition('fid', \array_map(static fn (FileInterface $file): int => (int) $file->id(), $files), 'IN')
      ->execute();
    $this->graph = $this->newGraph();
    $this->buildGraph();

    $untracked = function (): array {
      $rows = [];
      foreach ($this->untracked()->entries() as $file) {
        $rows[$file->uri] = \array_map(static fn (Reports\Referrer $referrer): string => $referrer->label, $file->usedBy);
      }

      return $rows;
    };
    $this->assertByStates([
      'current' => ['public://current.pdf' => ['Current page']],
      'current and future' => ['public://current.pdf' => ['Current page'], 'public://draft.pdf' => ['Drafted page']],
      'past and current' => ['public://current.pdf' => ['Current page'], 'public://past.pdf' => ['Revised page']],
      'every state' => ['public://current.pdf' => ['Current page'], 'public://draft.pdf' => ['Drafted page'], 'public://past.pdf' => ['Revised page']],
    ], $untracked);
    // The count reads the files once for each counted state, and counts each file once.
    $this->config('auditfiles.settings')->set('revisions', self::STATES['current and future'])->save();
    self::assertSame(2, $this->untracked()->entries()->total());
  }

  /**
   * Tests that the media reports count a reference to a media item only in the counted states.
   *
   * A media item that only a past revision or a draft references is unused until the state is counted. A reference to
   * a deleted media item is listed only in a counted state. The file of an older revision of a media item is outside
   * media until Past is counted.
   */
  public function testMediaReports(): void {
    $this->createRevisedSite();
    $this->build(['file', 'media', 'node']);

    $unused = function (): array {
      $labels = [];
      foreach ((new Reports\UnusedMedia\UnusedMedia($this->files(), $this->container->get(Reports\EntityPages::class), $this->container->get(GraphFacets::class)))->entries() as $media) {
        $labels[] = $media->label;
      }

      return $labels;
    };
    $this->assertByStates([
      'current' => ['Draft media', 'Past media'],
      'current and future' => ['Past media'],
      'past and current' => ['Draft media'],
      'every state' => [],
    ], $unused);

    $missing = function (): array {
      $report = new Reports\MissingMedia\MissingMedia(new BrokenReferences($this->graph, $this->container->get(GraphEntities::class), $this->container->get('router.route_provider')), $this->auditedRevisions());
      $referrers = [];
      foreach ($report->entries() as $reference) {
        $referrers[] = $reference->referrer;
      }
      \sort($referrers);

      return $referrers;
    };
    $this->assertByStates([
      'current' => ['Current page'],
      'current and future' => ['Current page', 'Drafted page'],
      'past and current' => ['Current page', 'Revised page'],
      'every state' => ['Current page', 'Drafted page', 'Revised page'],
    ], $missing);

    // The files of the file field are outside media in every state. Each file has the referrers of the counted states.
    $outside = function (): array {
      $report = new Reports\FilesOutsideMedia\FilesOutsideMedia($this->files(), $this->map(), $this->fileReferrers(), $this->container->get('module_handler'), $this->container->get(Reports\EntityPages::class));
      $rows = [];
      foreach ($report->entries() as $file) {
        $rows[$file->uri] = \array_map(static fn (Reports\Referrer $referrer): string => $referrer->label, $file->usedBy);
      }

      return $rows;
    };
    // The file of a deleted media item is outside media in every state, and nothing uses the file.
    $retired = ['public://retired-current.pdf' => [], 'public://retired-draft.pdf' => [], 'public://retired-past.pdf' => []];
    $this->assertByStates([
      'current' => ['public://current.pdf' => ['Current page'], 'public://draft.pdf' => [], 'public://old-source.pdf' => [], 'public://past.pdf' => []] + $retired,
      'current and future' => ['public://current.pdf' => ['Current page'], 'public://draft.pdf' => ['Drafted page'], 'public://old-source.pdf' => [], 'public://past.pdf' => []] + $retired,
      'past and current' => ['public://current.pdf' => ['Current page'], 'public://draft.pdf' => [], 'public://past.pdf' => ['Revised page']] + $retired,
      'every state' => ['public://current.pdf' => ['Current page'], 'public://draft.pdf' => ['Drafted page'], 'public://past.pdf' => ['Revised page']] + $retired,
    ], $outside);

    // The media item is of the file of the current revision, whether or not Past is counted.
    foreach (self::STATES as $name => $states) {
      $this->config('auditfiles.settings')->set('revisions', $states)->save();
      $uris = [];
      foreach ($this->map()->links() as $link) {
        $uris[(string) $link->props->string('label')] = $link->fileProps?->string('uri');
      }
      self::assertSame('public://new-source.pdf', $uris['Revised media'] ?? NULL, $name);
    }
  }

  /**
   * Tests that the Broken file links report lists a file only when content links to the file in a counted state.
   */
  public function testBrokenFileLinks(): void {
    $this->createRevisedSite();
    $this->build(['file', 'media', 'node']);

    $broken = function (): array {
      $rows = [];
      foreach ((new Reports\MissingFiles\MissingFiles($this->files(), $this->fileReferrers()))->entries() as $file) {
        $rows[$file->uri] = \array_map(static fn (Reports\Referrer $referrer): string => $referrer->label, $file->usedBy);
      }

      return $rows;
    };
    $this->assertByStates([
      'current' => ['public://gone-current.pdf' => ['Current page']],
      'current and future' => ['public://gone-current.pdf' => ['Current page'], 'public://gone-draft.pdf' => ['Drafted page']],
      'past and current' => ['public://gone-current.pdf' => ['Current page'], 'public://gone-past.pdf' => ['Revised page']],
      'every state' => ['public://gone-current.pdf' => ['Current page'], 'public://gone-draft.pdf' => ['Drafted page'], 'public://gone-past.pdf' => ['Revised page']],
    ], $broken);
  }

  /**
   * Asserts what a report lists with each setting of the counted states.
   *
   * @param array<string, array<array-key, mixed>> $expected
   *   What the report lists, by the name of the states (STATES).
   * @param \Closure(): array<array-key, mixed> $listed
   *   Reads what the report lists with the current settings.
   */
  private function assertByStates(array $expected, \Closure $listed): void {
    foreach (self::STATES as $name => $states) {
      $this->config('auditfiles.settings')->set('revisions', $states)->save();
      self::assertSame($expected[$name], $listed(), $name);
    }
  }

  /**
   * Creates the site: a reference of each kind in the current, past and future states.
   *
   * @return list<\Drupal\file\FileInterface>
   *   The files of the file field: the current file, the past file, then the future file.
   */
  private function createRevisedSite(): array {
    $link = fn (string $name): array => [
      'value' => \sprintf('<a href="%s">File</a>', $this->container->get('file_url_generator')->generateString('public://' . $name)),
      'format' => 'full_html',
    ];
    $ids = static fn (MediaInterface ...$media): array => \array_map(static fn (MediaInterface $item): int|string|null => $item->id(), $media);
    $file = fn (string $name): FileInterface => $this->createFile('public://' . $name, $name);
    $media = fn (string $name, string $file): MediaInterface => $this->createFileMedia('document', $name, $this->createFile('public://' . $file, $file));

    // A media item whose first revision has one file, and whose current revision has another file.
    $revised = $media('Revised media', 'old-source.pdf');
    $revised->set('field_media_file', ['target_id' => $file('new-source.pdf')->id()])->setNewRevision();
    $revised->save();

    $retired = [$media('Retired current', 'retired-current.pdf'), $media('Retired past', 'retired-past.pdf'), $media('Retired draft', 'retired-draft.pdf')];
    $files = [$file('current.pdf'), $file('past.pdf'), $file('draft.pdf')];

    Node::create([
      'type' => 'page',
      'title' => 'Current page',
      'field_attachment' => ['target_id' => $files[0]->id()],
      'field_media' => $ids($media('Current media', 'current-media.pdf'), $revised, $retired[0]),
      'body' => $link('gone-current.pdf'),
    ])->save();

    // The first revision has the references, and the current revision has none.
    $page = Node::create([
      'type' => 'page',
      'title' => 'Revised page',
      'field_attachment' => ['target_id' => $files[1]->id()],
      'field_media' => $ids($media('Past media', 'past-media.pdf'), $retired[1]),
      'body' => $link('gone-past.pdf'),
    ]);
    $page->save();
    $page->set('field_attachment', NULL)->set('field_media', [])->set('body', NULL)->setNewRevision();
    $page->save();

    // The default revision has no reference, and a draft has the references.
    $page = Node::create(['type' => 'page', 'title' => 'Drafted page']);
    $page->save();
    self::assertInstanceOf(NodeInterface::class, $page);
    $page->set('field_attachment', ['target_id' => $files[2]->id()])->set('field_media', $ids($media('Draft media', 'draft-media.pdf'), $retired[2]))->set('body', $link('gone-draft.pdf'));
    $page->setNewRevision();
    $page->isDefaultRevision(FALSE);
    $page->save();

    foreach ($retired as $item) {
      $item->delete();
    }

    return $files;
  }

  /**
   * Builds the graph of the site, with the file usage source.
   */
  private function buildGraph(): void {
    $this->build(['file', 'media', 'node'], [...GraphSources::OWN, FileUsageSource::class]);
  }

  /**
   * Gets the `uri` of each entry of a report, in report order.
   *
   * @param iterable<object> $entries
   *   The entries.
   *
   * @return list<string>
   *   The uris.
   */
  private function uris(iterable $entries): array {
    $uris = [];
    foreach ($entries as $entry) {
      self::assertObjectHasProperty('uri', $entry);
      $uris[] = (string) $entry->uri;
    }

    return $uris;
  }

  private function staleUsage(): Reports\UsedNotReferenced\UsedNotReferenced {
    return new Reports\UsedNotReferenced\UsedNotReferenced($this->files(), $this->usageGraphs(), $this->container->get(Reports\EntityPages::class));
  }

  private function untracked(): Reports\ReferencedNotUsed\ReferencedNotUsed {
    return new Reports\ReferencedNotUsed\ReferencedNotUsed($this->files(), $this->usageGraphs(), $this->fileReferrers(), $this->container->get(Reports\EntityPages::class));
  }

  private function fileReports(): Reports\FileReports {
    return new Reports\FileReports($this->graph, $this->files(), $this->usageGraphs(), new ServiceLocator([]));
  }

  /**
   * Checks whether the audited graph has the file usage source, as the container would be built with the test config.
   */
  private function usageGraphs(): FileUsageGraphs {
    return new FileUsageGraphs($this->container->get('entity_type.manager'), new AuditedGraph(AuditfilesServiceProvider::fromStorage($this->container->get('config.storage'))));
  }

}

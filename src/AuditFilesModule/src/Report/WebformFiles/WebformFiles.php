<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\WebformFiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\user\UserInterface;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;

/**
 * The Webform files report.
 *
 * The report lists each file uploaded with a webform submission, in `uri` order. The uploads are the edges from a
 * submission node to a file entity node with `present` (WebformListener). Each entry has the webform, the submission,
 * the user who made the submission, and the webform element of the upload.
 *
 * The webforms, the owners and the element titles are read from the submission entities, only for the files on the
 * page of the query. Without the Webform module, the report is not available.
 *
 * @implements Reports\FileReportInterface<Reports\WebformFiles\WebformFileCollection>
 *
 * @internal
 */
final readonly class WebformFiles implements Reports\FileReportInterface {

  /**
   * How many nodes are read at a time, for the edges and the files.
   */
  private const CHUNK = 500;

  public function __construct(
    private FileNodes $files,
    private GraphStoreInterface $graph,
    private EntityTypeManagerInterface $entityTypeManager,
    private ModuleHandlerInterface $moduleHandler,
    private Reports\EntityPages $pages,
  ) {
  }

  public function available(): bool {
    return $this->moduleHandler->moduleExists('webform');
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): WebformFileCollection {
    return new WebformFileCollection(
      query: $query,
      count: fn(): int => \count($this->uploads($query)),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'file-id' => new TranslatableMarkup('File ID'),
        'label' => new TranslatableMarkup('File'),
        'uri' => new TranslatableMarkup('URI'),
        'webform' => new TranslatableMarkup('Webform'),
        'submission' => new TranslatableMarkup('Submission'),
        'owner' => new TranslatableMarkup('Submitted by'),
        'element' => new TranslatableMarkup('Element'),
      ],
      entries: $this->entries($query),
      row: static fn(WebformFile $file): array => [
        'file-id' => $file->fileId,
        'label' => Export\ExportLink::of($file->label, $file->url, $file->graph),
        'uri' => $file->uri,
        'webform' => Export\ExportLink::of($file->webform, $file->webformUrl),
        'submission' => Export\ExportLink::of($file->submission, $file->submissionUrl),
        'owner' => Export\ExportLink::of($file->owner, $file->ownerUrl),
        'element' => $file->element,
      ],
      categorical: ['webform'],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\WebformFiles\WebformFile>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $uploads = $this->uploads($query);
    $page = $query->slice($uploads);

    $ids = \array_map(static fn(array $upload): string => Bridge\Node\DrupalEntityNode::parse($upload['submission'])->id, $page);
    $submissions = $ids === [] ? [] : $this->entityTypeManager->getStorage('webform_submission')->loadMultiple($ids);

    $entries = [];
    foreach ($this->pages->loaded($page, static fn(array $upload): array => [$upload['file']]) as $upload) {
      $fileId = $upload['file']->drupalEntity->id;
      $submissionId = Bridge\Node\DrupalEntityNode::parse($upload['submission'])->id;
      $submission = $submissions[$submissionId] ?? NULL;
      $submission = $submission instanceof WebformSubmissionInterface ? $submission : NULL;
      $webform = $submission?->getWebform();
      $webform = $webform instanceof WebformInterface ? $webform : NULL;
      $viewable = $submission?->access('view') === TRUE;
      [$owner, $ownerUrl] = self::owner($submission?->getOwner());
      $entries[] = new WebformFile(
        fileId: $fileId,
        label: $upload['props']->string('label') ?? $fileId,
        uri: $upload['props']->string('uri') ?? '',
        url: $this->pages->view($upload['file'], $upload['props']),
        graph: $this->files->graph($upload['file']->id()),
        webform: (string) ($webform?->label() ?? ''),
        webformUrl: $webform?->toUrl(),
        submission: $viewable ? (string) $submission->label() : (string) new TranslatableMarkup('Submission @id', ['@id' => $submissionId]),
        submissionUrl: $viewable ? $submission->toUrl() : NULL,
        submissionGraph: $this->files->graph($upload['submission']),
        owner: $owner,
        ownerUrl: $ownerUrl,
        element: self::element($webform, $upload['field']),
        elementKey: $upload['field'],
      );
    }

    return [\count($uploads), $entries];
  }

  /**
   * Reads the uploads whose file matches the query filter, in `uri` order.
   *
   * The submission nodes are read first, then the edges from the submissions to file entity nodes, then the file
   * entity nodes that match the filter.
   *
   * @return list<array{submission: \Dpi\Graph\Id\NodeId, field: string, file: \Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, props: \Dpi\Graph\Props\NodePropsInterface}>
   *   The uploads.
   */
  private function uploads(Reports\ReportQuery $query): array {
    if (!$this->available()) {
      return [];
    }

    $submissions = [];
    foreach ($this->graph->nodes(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('id', Bridge\Node\DrupalEntityNode::PREFIX . 'webform_submission:')])) as $node => $props) {
      $submissions[] = $node->id();
    }

    $edges = [];
    $fileIds = [];
    foreach (\array_chunk($submissions, self::CHUNK) as $chunk) {
      foreach ($this->graph->edges(new Filter\Criteria\EdgeCriteria(from: $chunk)) as $edge => $props) {
        $to = $edge->to->id();
        if (\str_starts_with($to->value, Bridge\Node\DrupalEntityNode::PREFIX . 'file:')) {
          $edges[] = [$edge->from->id(), $to, $props->string('field') ?? ''];
          $fileIds[$to->value] = $to;
        }
      }
    }

    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, \Dpi\Graph\Node\NodeWithProps> $files */
    $files = new Id\IdMap();
    foreach (\array_chunk(\array_values($fileIds), self::CHUNK) as $chunk) {
      foreach ($this->files->entities(text: FileNodes::uriContains($query->search), conditions: $query->conditions, ids: $chunk) as $node => $props) {
        $files[$node->id()] = new Node\NodeWithProps($node, $props);
      }
    }

    $uploads = [];
    foreach ($edges as [$submission, $to, $field]) {
      $file = $files[$to] ?? NULL;
      if ($file !== NULL && $file->node instanceof Bridge\Node\DrupalEntityNode) {
        $key = ($file->props->string('uri') ?? '') . "\0" . $to->value . "\0" . $submission->value;
        $uploads[$key] = ['submission' => $submission, 'field' => $field, 'file' => $file->node, 'props' => $file->props];
      }
    }
    \ksort($uploads, \SORT_STRING);

    return \array_values($uploads);
  }

  /**
   * Gets the name and the account page of the user who made a submission.
   *
   * @return array{string, \Drupal\Core\Url|null}
   *   The name, then the account page, or NULL for a visitor or when the user cannot view the account.
   */
  private static function owner(?UserInterface $owner): array {
    return match (TRUE) {
      $owner === NULL => ['', NULL],
      $owner->isAnonymous() => [(string) new TranslatableMarkup('Anonymous'), NULL],
      $owner->access('view') => [(string) $owner->getDisplayName(), $owner->toUrl()],
      default => [(string) new TranslatableMarkup('User @id', ['@id' => (string) $owner->id()]), NULL],
    };
  }

  /**
   * Gets the titles of the webform elements of an upload, comma separated.
   *
   * Each element key without a title, or without the webform, is shown as the key.
   */
  private static function element(?WebformInterface $webform, string $field): string {
    $titles = [];
    foreach (\explode(',', $field) as $key) {
      $element = $key === '' ? NULL : $webform?->getElement($key);
      $title = \is_array($element) ? ($element['#title'] ?? NULL) : NULL;
      $titles[] = \is_string($title) || $title instanceof \Stringable ? (string) $title : $key;
    }

    return \implode(', ', \array_filter($titles, static fn(string $title): bool => $title !== ''));
  }

}

<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\reachability\Export;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchRedirects;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrls;

/**
 * Reads the URLs of a report from the URL table.
 *
 * - Lists the URLs whose report column (ReachabilityReport::column()) is 1, filtered by UrlFilter, in the order of UrlSort
 *   (URL order by default).
 * - Reads the URL table, never the graph: a page of rows with the last fetch of each URL (Fetches::STATE_TABLE), then
 *   the origins of those rows. The last fetch is of the report's use (ReachabilityReport::kind()): the page for Links,
 *   the oEmbed response for Media.
 * - Origins depend on the report: content that links to the URL for Links. For Media, the origins are the media items,
 *   and what uses the URL as media without a media item, such as a page with the video in a video embed field.
 * - An entity origin, such as `drupal:entity:node:34`, shows as its label, linked to its page. The entities of a page
 *   are loaded together, by entity type.
 * - Any other origin, or a deleted entity, shows as the node id.
 *
 * @internal
 */
final readonly class UrlReport {

  /**
   * How many URLs one read of an export reads.
   */
  private const EXPORT_CHUNK = 500;

  /**
   * The SQL of each column a page sorts by (UrlSort), other than the URL.
   *
   * A URL never fetched has no last status or time, so the URL sorts as the lowest status and the oldest fetch, on
   * every database.
   */
  private const SORT_EXPRESSIONS = [
    'status' => 'COALESCE([s].[last_status], -1)',
    'host' => '[u].[host]',
    'provider' => '[u].[provider]',
    'fetched' => 'COALESCE([s].[last_fetched], 0)',
  ];

  public function __construct(
    private Connection $database,
    private EntityTypeManagerInterface $entityTypeManager,
    private RouteProviderInterface $routes,
    private GraphUrls $graphUrls,
  ) {
  }

  /**
   * Gets a page of the URLs of a report that match a filter.
   *
   * $offset is the number of URLs before the page. $limit is the most URLs on the page, or NULL for every URL after the
   * offset. URLs with the same $sort value are in URL order.
   *
   * @phpstan-param int<0, max> $offset
   * @phpstan-param positive-int|null $limit
   */
  public function entries(ReachabilityReport $report, UrlFilter $filter, int $offset = 0, ?int $limit = NULL, UrlSort $sort = new UrlSort()): UrlEntries {
    $count = $this->query($report, $filter)->countQuery()->execute()?->fetchField();
    $query = $this->query($report, $filter)->fields('u', ['url_hash', 'url', 'host', 'provider', 'created', 'revisions'])->fields('s', ['last_fetched', 'last_status', 'last_redirects', 'last_final_url_hash']);
    $direction = match ($sort->direction) {
      \SortDirection::Ascending => 'ASC',
      \SortDirection::Descending => 'DESC',
    };
    $expression = self::SORT_EXPRESSIONS[$sort->field] ?? NULL;
    if ($expression !== NULL) {
      $query->addExpression($expression, 'sort_value');
      $query->orderBy('sort_value', $direction);
    }
    $query->orderBy('u.url', $expression === NULL ? $direction : 'ASC');
    if ($limit !== NULL || $offset > 0) {
      $query->range($offset, $limit ?? \PHP_INT_MAX);
    }

    return new UrlEntries(
      total: \is_numeric($count) ? \max(0, (int) $count) : 0,
      entries: $this->build($report, \array_values(\array_map(static fn(object $row): array => (array) $row, $query->execute()?->fetchAll() ?? []))),
    );
  }

  /**
   * Builds the export table of every URL of a report that matches a filter (ReportExporter).
   *
   * The URLs are read a chunk at a time while a format writes the rows. The Links report has the number of redirects of
   * the last fetch, and the final URL. The number is empty for a URL never fetched. The final URL is empty when the last
   * fetch followed no redirect.
   *
   * @phpstan-return \Drupal\reachability\Export\ExportTable<\Drupal\reachability\Report\UrlEntry>
   */
  public function export(ReachabilityReport $report, UrlFilter $filter): Export\ExportTable {
    // Only the Links report has the columns of the redirects, because a media fetch records no redirects.
    $redirects = $report === ReachabilityReport::Links ? [
      'redirects' => new TranslatableMarkup('Redirects'),
      'final-url' => new TranslatableMarkup('Final URL'),
    ] : [];

    return new Export\ExportTable(
      columns: [
        'url' => new TranslatableMarkup('URL'),
        'status' => new TranslatableMarkup('Status'),
        ...$redirects,
        'host' => new TranslatableMarkup('Host'),
        'provider' => new TranslatableMarkup('Provider'),
        'fetched' => new TranslatableMarkup('Last fetched'),
        'revisions' => new TranslatableMarkup('Revisions'),
        'origins' => $report->originsLabel(),
      ],
      entries: (function () use ($report, $filter): \Generator {
        for ($offset = 0; ($entries = $this->entries($report, $filter, $offset, self::EXPORT_CHUNK))->entries !== []; $offset += self::EXPORT_CHUNK) {
          yield from $entries;
        }
      })(),
      row: static fn(UrlEntry $entry): array => [
        'url' => $entry->url,
        'host' => $entry->host,
        'provider' => $entry->provider,
        'status' => new Export\ExportFill(
          value: $entry->status === NULL || $entry->status === 0 ? (string) $entry->statusText() : $entry->status,
          rgb: $entry->statusClass()->fill(),
        ),
        'redirects' => $entry->fetched === NULL ? NULL : ($entry->redirects?->count() ?? 0),
        'final-url' => $entry->finalUrl(),
        'fetched' => Export\ExportTable::time($entry->fetched),
        'revisions' => \implode(', ', \array_map(static fn(Bridge\Revision\RevisionState $state): string => (string) GraphRevisions::label($state), [...$entry->revisions ?? []])),
        // In the Media report, the uses without a media item are one line after the media items.
        'origins' => $report === ReachabilityReport::Media
          ? Export\ExportTable::origins($entry->mediaItems(), $entry->withoutMediaItemLabel()?->render())
          : Export\ExportTable::origins($entry->origins),
      ],
      categorical: ['provider'],
    );
  }

  /**
   * Gets the HTTP status codes of the last fetches of the URLs of a report, for the status filter.
   *
   * @return list<int>
   *   The status codes, each once, in order. No response (0) is left out.
   */
  public function statuses(ReachabilityReport $report): array {
    $query = $this->database->select(TrackedUrls::TABLE, 'u')->condition('u.' . $report->column(), 1);
    $query->innerJoin(Fetches::STATE_TABLE, 's', '[s].[url_hash] = [u].[url_hash] AND [s].[kind] = :kind', [':kind' => $report->kind()->value]);
    $statuses = $query->fields('s', ['last_status'])->condition('s.last_status', 0, '>')->distinct()->orderBy('s.last_status')->execute()?->fetchCol() ?? [];

    return \array_values(\array_map(\intval(...), \array_filter($statuses, \is_numeric(...))));
  }

  /**
   * Gets the revision states that one or more URLs of a report have, for the revision filter.
   *
   * Each report is about one use: links or media. The states come from the origins with that use. When a URL has no
   * origin with that use, the states saved on the URL are used (withoutOrigins()). For example, a draft links to a
   * video, and a current media item is the same video. The video is current in the Media report and future in the
   * Links report.
   */
  public function revisions(ReachabilityReport $report): Bridge\Revision\RevisionStates {
    $origins = $this->database->select(TrackedUrls::ORIGIN_TABLE, 'o')->condition('o.' . $report->column(), 1)->fields('o', ['revisions'])->distinct()->execute()?->fetchCol() ?? [];
    $urls = $this->database->select(TrackedUrls::TABLE, 'u')->condition('u.' . $report->column(), 1)->where(self::withoutOrigins($report))->fields('u', ['revisions'])->distinct()->execute()?->fetchCol() ?? [];

    return \array_reduce([...$origins, ...$urls], static fn(int $bits, mixed $value): int => $bits | (\is_numeric($value) ? (int) $value : 0), 0)
      |> Bridge\Revision\RevisionStates::fromBits(...);
  }

  /**
   * Gets the providers of the URLs of a report, for the provider filter.
   *
   * @return list<string>
   *   The providers, each once, in order.
   */
  public function providers(ReachabilityReport $report): array {
    $providers = $this->database->select(TrackedUrls::TABLE, 'u')->condition('u.' . $report->column(), 1)->fields('u', ['provider'])->distinct()->orderBy('u.provider')->execute()?->fetchCol() ?? [];

    return \array_filter($providers, \is_scalar(...))
      |> \array_values(...)
      |> (static fn(array $providers): array => \array_map(\strval(...), $providers));
  }

  /**
   * Builds the query of the URLs of a report that match a filter, without fields.
   *
   * The URL table is `u`, and the fetch state of each URL of the report's use, for the last fetch, is `s`.
   */
  private function query(ReachabilityReport $report, UrlFilter $filter): SelectInterface {
    $query = $this->database->select(TrackedUrls::TABLE, 'u')->condition('u.' . $report->column(), 1);
    $query->leftJoin(Fetches::STATE_TABLE, 's', '[s].[url_hash] = [u].[url_hash] AND [s].[kind] = :kind', [':kind' => $report->kind()->value]);
    if (\is_int($filter->status)) {
      $query->condition('s.last_status', $filter->status);
    }
    elseif ($filter->status === FetchStatus::NotFetched) {
      $query->isNull('s.last_status');
    }
    elseif ($filter->status === FetchStatus::NoResponse) {
      $query->condition('s.last_status', 0);
    }
    elseif ($filter->status !== NULL) {
      $query->condition('s.last_status', $filter->status->range(), 'BETWEEN');
    }
    // The hash of the final URL is set exactly when the last fetch was redirected, and the column has an index. A URL
    // never fetched matches neither value of the filter.
    if ($filter->redirected === TRUE) {
      $query->isNotNull('s.last_final_url_hash');
    }
    elseif ($filter->redirected === FALSE) {
      $query->isNotNull('s.last_fetched')->isNull('s.last_final_url_hash');
    }
    if ($filter->host !== NULL) {
      $query->condition('u.host', $filter->host);
    }
    if ($filter->provider !== NULL) {
      $query->condition('u.provider', $filter->provider);
    }
    if ($filter->search !== NULL) {
      $query->condition('u.url', '%' . $this->database->escapeLike($filter->search) . '%', 'LIKE');
    }
    if ($filter->revision !== NULL) {
      // The states are bits (RevisionStates::bits()). The bits come from the origins with the use of the report, or
      // else from the URL.
      $query->where(
        \sprintf('(EXISTS (SELECT 1 FROM {%s} [o] WHERE [o].[url_hash] = [u].[url_hash] AND [o].[%s] = 1 AND ([o].[revisions] & :origin_revision) <> 0) OR (([u].[revisions] & :url_revision) <> 0 AND %s))', TrackedUrls::ORIGIN_TABLE, $report->column(), self::withoutOrigins($report)),
        [':origin_revision' => $filter->revision->bit(), ':url_revision' => $filter->revision->bit()],
      );
    }

    return $query;
  }

  /**
   * Gets the SQL condition for a URL (`u`) that has no origin with the use of the report.
   */
  private static function withoutOrigins(ReachabilityReport $report): string {
    return \sprintf('NOT EXISTS (SELECT 1 FROM {%s} [w] WHERE [w].[url_hash] = [u].[url_hash] AND [w].[%s] = 1)', TrackedUrls::ORIGIN_TABLE, $report->column());
  }

  /**
   * Builds the entries of rows of the URL table, with the origins of each row that have the use of the report.
   *
   * $rows have `url_hash`, `url`, `host`, `provider`, `created` and `revisions`, and `last_fetched`, `last_status`,
   * `last_redirects` and `last_final_url_hash` of the fetch state, NULL for a URL never fetched. The entries are in the
   * order of the rows. The revision states of an entry come from the origins, or from the URL when no origin has the
   * use of the report. Each entry has the number of fetches kept of the kind of the report.
   *
   * @phpstan-param list<array<string, mixed>> $rows
   * @phpstan-return list<\Drupal\reachability\Report\UrlEntry>
   */
  private function build(ReachabilityReport $report, array $rows): array {
    if ($rows === []) {
      return [];
    }
    $origins = [];
    $states = [];
    $hashes = \array_map(static fn(array $row): string => self::text($row['url_hash'] ?? NULL), $rows);
    // The origins of the report's use: the content that links to the URL, or the media items of the URL.
    $query = $this->database->select(TrackedUrls::ORIGIN_TABLE, 'o')->fields('o', ['url_hash', 'origin', 'revisions'])->condition('o.url_hash', $hashes, 'IN')->condition('o.' . $report->column(), 1)->orderBy('o.origin');
    foreach ($query->execute() ?? [] as $row) {
      $row = (array) $row;
      $hash = self::text($row['url_hash'] ?? NULL);
      $origins[$hash][] = self::text($row['origin'] ?? NULL);
      $states[$hash] = ($states[$hash] ?? 0) | (\is_numeric($row['revisions'] ?? NULL) ? (int) $row['revisions'] : 0);
    }
    $resolved = $this->origins(\array_merge(...\array_values($origins)));

    $query = $this->database->select(Fetches::TABLE, 'f')->fields('f', ['url_hash'])->condition('f.url_hash', $hashes, 'IN')->condition('f.kind', $report->kind()->value)->groupBy('f.url_hash');
    $query->addExpression('COUNT(*)', 'fetches');
    $fetches = $query->execute()?->fetchAllKeyed() ?? [];

    $entries = [];
    foreach ($rows as $row) {
      $hash = self::text($row['url_hash'] ?? NULL);
      $url = self::text($row['url'] ?? NULL);
      $created = $row['created'] ?? NULL;
      $fetched = $row['last_fetched'] ?? NULL;
      $status = $row['last_status'] ?? NULL;
      $redirects = $row['last_redirects'] ?? NULL;
      $finalUrlHash = $row['last_final_url_hash'] ?? NULL;
      $entries[] = new UrlEntry(
        url: $url,
        host: self::text($row['host'] ?? NULL),
        provider: self::text($row['provider'] ?? NULL),
        created: \is_numeric($created) ? (int) $created : 0,
        origins: \array_map(static fn(string $origin): Origin => $resolved[$origin], $origins[$hash] ?? []),
        graph: $this->graph($this->graphUrls->resolve($url)[1] ?? NULL),
        fetched: \is_numeric($fetched) ? (int) $fetched : NULL,
        status: \is_numeric($status) ? (int) $status : NULL,
        hash: $hash,
        revisions: Bridge\Revision\RevisionStates::fromBits($states[$hash] ?? (\is_numeric($row['revisions'] ?? NULL) ? (int) $row['revisions'] : 0)),
        fetches: \is_numeric($fetches[$hash] ?? NULL) ? \max(0, (int) $fetches[$hash]) : 0,
        redirects: FetchRedirects::fromStored(\is_string($redirects) ? $redirects : NULL),
        finalUrlHash: \is_string($finalUrlHash) ? $finalUrlHash : NULL,
      );
    }

    return $entries;
  }

  /**
   * Resolves origins to the label and page of each entity, loading the entities of each entity type together.
   *
   * @phpstan-param list<string> $ids
   *
   * @return array<string, \Drupal\reachability\Report\Origin>
   *   The origins, keyed by id.
   */
  private function origins(array $ids): array {
    $byType = [];
    foreach (\array_unique($ids) as $id) {
      try {
        $entity = Bridge\Node\DrupalEntityNode::parse(Id\NodeId::of($id));
        $byType[$entity->entityTypeId][$entity->id][] = $id;
      }
      catch (\InvalidArgumentException) {
        // Not an entity, such as a menu.
      }
    }

    $origins = [];
    foreach ($byType as $entityTypeId => $byEntity) {
      $entities = $this->entityTypeManager->hasDefinition($entityTypeId) ? $this->entityTypeManager->getStorage($entityTypeId)->loadMultiple(\array_map(\strval(...), \array_keys($byEntity))) : [];
      foreach ($entities as $entityId => $entity) {
        try {
          $url = $entity->hasLinkTemplate('canonical') ? $entity->toUrl() : NULL;
        }
        catch (\Exception) {
          $url = NULL;
        }
        foreach ($byEntity[$entityId] ?? [] as $id) {
          $origins[$id] = new Origin(
            id: $id,
            label: (string) ($entity->label() ?? $id),
            url: $url,
            graph: $this->graph(Id\NodeId::of($id)),
            node: $entity instanceof ContentEntityInterface ? Bridge\Node\DrupalEntityNode::fromEntity($entity) : NULL,
          );
        }
      }
    }
    foreach (\array_unique($ids) as $id) {
      $origins[$id] ??= new Origin(
        id: $id,
        label: $id,
        url: NULL,
        graph: $this->graph(Id\NodeId::of($id)),
      );
    }

    return $origins;
  }

  /**
   * Reads a column value of a row as text: an empty string for a value that is not scalar.
   */
  private static function text(mixed $value): string {
    return \is_scalar($value) ? (string) $value : '';
  }

  /**
   * Gets the graph page of a node, or NULL when there is no node, or the site has no graph page.
   */
  private function graph(?Id\NodeId $id): ?Url {
    return $id !== NULL && $this->routes->getRoutesByNames(['graph.node']) !== [] ? Url::fromRoute('graph.node', ['subject' => $id->value]) : NULL;
  }

}

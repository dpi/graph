<?php

declare(strict_types=1);

namespace Drupal\reachability\Url;

use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Uri\WhatWg\Url;

/**
 * A URL of another site, as tracked in the URL table (TrackedUrls).
 *
 * - `url`: the canonical URL of a remote resource (RemoteResource).
 * - `host`: the host, lower case, `www.` kept.
 * - `provider`: `youtube`, `vimeo`, or `web` for any other page.
 * - `hash`: the SHA-256 of the URL as hex, which identifies the URL in the table.
 * - `origins`: the ids of the source nodes the URL came from (Origins).
 * - `link` and `media`: whether content links to the URL, and whether a remote
 *   media item is of the URL. A URL can be both.
 * - `originUses`: the use of each origin. An origin not listed is a link origin.
 * - `revisions`: the revision states the site uses the URL in (past, current,
 *   future), as bits (RevisionStates::bits()), and `originRevisions` those of
 *   each origin.
 *
 * @internal
 */
final readonly class TrackedUrl {

  public const LINK = 1;

  public const MEDIA = 2;

  /**
   * The origins are each once, in byte order (Origins::sorted()). $originUses has the uses of each origin that is not
   * only a link origin, as LINK and MEDIA bits, keyed by origin, in byte order.
   *
   * @phpstan-param non-empty-string $url
   * @phpstan-param non-empty-string $hash
   * @phpstan-param non-empty-string $host
   * @phpstan-param non-empty-string $provider
   * @phpstan-param list<string> $origins
   * @phpstan-param array<string, int<1, 3>> $originUses
   * @phpstan-param array<string, int> $originRevisions
   */
  private function __construct(
    public string $url,
    public string $hash,
    public string $host,
    public string $provider,
    public array $origins,
    public bool $link = FALSE,
    public bool $media = FALSE,
    public array $originUses = [],
    public int $revisions = 0,
    public array $originRevisions = [],
  ) {
  }

  /**
   * Creates the tracked URL of a remote resource.
   *
   * The host is read from the canonical URL, which is already normalised: lower case, without a port or a trailing
   * dot. Returns NULL when the canonical URL has no host, such as a `mailto:` URL.
   *
   * @phpstan-param iterable<\Dpi\Graph\Id\NodeId|string> $origins
   */
  public static function fromResource(
    Source\Remote\RemoteResource $resource,
    iterable $origins = [],
    bool $link = FALSE,
    bool $media = FALSE,
  ): ?self {
    $host = Url::parse($resource->url)?->getUnicodeHost();
    if ($host === NULL || $resource->url === '') {
      return NULL;
    }
    $host = \rtrim($host, '.');
    if ($host === '') {
      return NULL;
    }

    return new self(
      url: $resource->url,
      hash: self::hash($resource->url),
      host: $host,
      provider: $resource->provider,
      origins: Sync\Origins::sorted($origins),
      link: $link,
      media: $media,
    );
  }

  /**
   * Gets the URL with other origins, each once, in byte order.
   *
   * @phpstan-param list<string> $origins
   */
  public function withOrigins(array $origins): self {
    return clone($this, ['origins' => $origins]);
  }

  /**
   * Gets the URL with other uses: linked to, of a remote media item, or both.
   *
   * $originUses has the uses of each origin that is not only a link origin, keyed by origin, in byte order.
   *
   * @phpstan-param array<string, int<1, 3>> $originUses
   */
  public function withUses(bool $link, bool $media, array $originUses = []): self {
    return clone($this, ['link' => $link, 'media' => $media, 'originUses' => $originUses]);
  }

  /**
   * Gets the URL with other revision states, as bits.
   *
   * $revisions are the states of the URL. $originRevisions are the states of each origin, keyed by origin.
   *
   * @phpstan-param array<string, int> $originRevisions
   */
  public function withRevisions(int $revisions, array $originRevisions = []): self {
    \ksort($originRevisions, \SORT_STRING);

    return clone($this, ['revisions' => $revisions, 'originRevisions' => $originRevisions]);
  }

  /**
   * Gets the URL with the origins and uses of the URL and of another node with the same URL.
   *
   * A graph seeded before a change of the normalisation can have a URL on several remote nodes.
   */
  public function merge(self $other): self {
    $uses = [];
    foreach ([$this, $other] as $url) {
      foreach ($url->origins as $origin) {
        $uses[$origin] = ($uses[$origin] ?? 0) | $url->originUse($origin);
      }
    }
    \ksort($uses, \SORT_STRING);
    $originUses = [];
    foreach ($uses as $origin => $use) {
      if ($use === self::MEDIA || $use === (self::LINK | self::MEDIA)) {
        $originUses[(string) $origin] = $use;
      }
    }

    $originRevisions = $this->originRevisions;
    foreach ($other->originRevisions as $origin => $bits) {
      $originRevisions[$origin] = ($originRevisions[$origin] ?? 0) | $bits;
    }
    \ksort($originRevisions, \SORT_STRING);

    return clone($this, [
      'origins' => \array_map(\strval(...), \array_keys($uses)),
      'link' => $this->link || $other->link,
      'media' => $this->media || $other->media,
      'originUses' => $originUses,
      'revisions' => $this->revisions | $other->revisions,
      'originRevisions' => $originRevisions,
    ]);
  }

  /**
   * Gets the uses of an origin of the URL, as LINK and MEDIA bits.
   *
   * @phpstan-return int<1, 3>
   */
  public function originUse(string $origin): int {
    return $this->originUses[$origin] ?? self::LINK;
  }

  /**
   * Creates a tracked URL from a row of the URL table.
   *
   * The origins are not in the row (TrackedUrls::ORIGIN_TABLE), so the URL has no origins.
   *
   * @param array<string, mixed> $row
   *   The row, with `url`, `url_hash`, `host` and `provider`, and `link`, `media` and `revisions` when selected.
   *
   * @throws \UnexpectedValueException
   *   When the row is missing a column, or a column is empty.
   */
  public static function fromRow(array $row): self {
    $column = static function (string $name) use ($row): string {
      $value = $row[$name] ?? NULL;
      return \is_string($value) && $value !== '' ? $value : throw new \UnexpectedValueException(\sprintf('The URL row has no %s.', $name));
    };

    return new self(
      url: $column('url'),
      hash: $column('url_hash'),
      host: $column('host'),
      provider: $column('provider'),
      origins: [],
      link: (bool) ($row['link'] ?? FALSE),
      media: (bool) ($row['media'] ?? FALSE),
      revisions: \is_numeric($row['revisions'] ?? NULL) ? (int) $row['revisions'] : 0,
    );
  }

  /**
   * Gets the fingerprint of the URL's origins, uses and revision states (fingerprint()).
   */
  public function fingerprintOf(): string {
    return self::fingerprint($this->origins, $this->link, $this->media, $this->originUses, $this->revisions, $this->originRevisions);
  }

  /**
   * Gets the hash that identifies a URL in the URL table.
   *
   * @return non-empty-string
   *   The SHA-256 of the URL, as hex.
   */
  public static function hash(string $url): string {
    return \hash('sha256', $url);
  }

  /**
   * Gets the fingerprint of the origins and uses of a URL, as the URL table stores the fingerprint (`origins_hash`).
   *
   * A sync compares the fingerprints, not the origins and uses, so the sync reads no origin rows to find a change.
   * $origins and $originUses are in byte order, as TrackedUrl has them.
   *
   * The revision states are in the fingerprint too, so a sync updates a URL whose revision states changed.
   *
   * @phpstan-param list<string> $origins
   * @phpstan-param array<string, int<1, 3>> $originUses
   * @phpstan-param array<string, int> $originRevisions
   *
   * @return string
   *   The XXH128 of the uses, the origins and the revision states, as hex, or an empty string for no origins and no
   *   use.
   */
  public static function fingerprint(array $origins, bool $link = FALSE, bool $media = FALSE, array $originUses = [], int $revisions = 0, array $originRevisions = []): string {
    if ($origins === [] && !$link && !$media) {
      return '';
    }
    $uses = '';
    foreach ($originUses as $origin => $use) {
      $uses .= $use . $origin . "\0";
    }
    $states = '';
    foreach ($originRevisions as $origin => $bits) {
      $states .= $bits . $origin . "\0";
    }

    return \hash('xxh128', ($link ? 'l' : '') . ($media ? 'm' : '') . "\n" . \implode("\0", $origins) . "\n" . $uses . "\n" . $revisions . "\n" . $states);
  }

}

<?php

declare(strict_types=1);

namespace Drupal\reachability\Sync;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;

/**
 * Records a request for a sync of every URL.
 *
 * The schedule checks for a request every minute (SyncRequestedUrls), and a worker then runs the sync. A request made
 * while another request waits replaces the waiting request, so many requests lead to one sync. The request is in the
 * key-value store, so a cache rebuild keeps the request, and a long-lived worker reads a request that another process
 * made.
 *
 * @internal
 */
final readonly class SyncRequest {

  /**
   * The key-value collection of the request.
   */
  public const COLLECTION = 'reachability.sync';

  /**
   * The key of the request in the collection.
   */
  private const KEY = 'request';

  public function __construct(
    private KeyValueFactoryInterface $keyValueFactory,
    private TimeInterface $time,
  ) {
  }

  /**
   * Requests a sync of every URL.
   */
  public function request(): void {
    $this->store()->set(self::KEY, ['time' => $this->time->getCurrentTime(), 'token' => \bin2hex(\random_bytes(8))]);
  }

  /**
   * Gets the time of the waiting request, as a Unix timestamp, or NULL when no request waits.
   */
  public function requestedAt(): ?int {
    $time = $this->read()['time'] ?? NULL;

    return \is_int($time) ? $time : NULL;
  }

  /**
   * Gets the token of the waiting request, or NULL when no request waits.
   *
   * Each request has another token. A sync reads the token before the sync reads the graph, and gives the token to
   * fulfil() afterwards.
   */
  public function token(): ?string {
    $token = $this->read()['token'] ?? NULL;

    return \is_string($token) ? $token : NULL;
  }

  /**
   * Removes the request with this token.
   *
   * A request made after the token was read has another token, and keeps waiting. So a change of the graph during a
   * sync leads to another sync.
   */
  public function fulfil(string $token): void {
    if ($this->token() === $token) {
      $this->store()->delete(self::KEY);
    }
  }

  /**
   * @phpstan-return array<mixed>
   */
  private function read(): array {
    $request = $this->store()->get(self::KEY);

    return \is_array($request) ? $request : [];
  }

  private function store(): KeyValueStoreInterface {
    return $this->keyValueFactory->get(self::COLLECTION);
  }

}

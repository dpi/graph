<?php

declare(strict_types=1);

namespace Drupal\reachability\Schedule;

use Symfony\Contracts\Cache\ItemInterface;

/**
 * A value of the schedule checkpoint, as CheckpointState computes the value.
 *
 * The checkpoint is kept until replaced, so an expiry or a tag is accepted and not kept.
 *
 * @internal
 */
final class CheckpointItem implements ItemInterface {

  private mixed $value = NULL;

  private bool $hit = FALSE;

  private function __construct(
    private readonly string $key,
  ) {
  }

  public static function of(string $key): self {
    return new self(key: $key);
  }

  public function getKey(): string {
    return $this->key;
  }

  public function get(): mixed {
    return $this->value;
  }

  public function isHit(): bool {
    return $this->hit;
  }

  public function set(mixed $value): static {
    $this->value = $value;
    $this->hit = TRUE;
    return $this;
  }

  public function expiresAt(?\DateTimeInterface $expiration): static {
    return $this;
  }

  public function expiresAfter(int|\DateInterval|null $time): static {
    return $this;
  }

  /**
   * @phpstan-param string|iterable<string> $tags
   */
  public function tag(string|iterable $tags): static {
    return $this;
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function getMetadata(): array {
    return [];
  }

}

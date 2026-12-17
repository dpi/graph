<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Log;

use Psr\Log\AbstractLogger;

/**
 * A logger that keeps the records, for tests.
 */
final class RecordingLogger extends AbstractLogger {

  /**
   * The records, each the level, the message and the context.
   *
   * @var list<array{mixed, string, array<mixed>}>
   */
  public array $records = [];

  /**
   * @param mixed $level
   *   The level.
   * @param string|\Stringable $message
   *   The message.
   * @param array<mixed> $context
   *   The context.
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    $this->records[] = [$level, (string) $message, $context];
  }

  /**
   * Gets the message of each record with the `@` placeholders replaced, keyed by a context value.
   *
   * @param string $key
   *   The context key, such as `url_hash`. A record without a string value at the key is left out.
   *
   * @return array<string, array{mixed, string}>
   *   The level and the message of the last record of each value.
   */
  public function messagesBy(string $key): array {
    $messages = [];
    foreach ($this->records as [$level, $message, $context]) {
      $value = $context[$key] ?? NULL;
      if (!\is_string($value)) {
        continue;
      }
      $placeholders = [];
      foreach ($context as $name => $replacement) {
        if (\is_string($name) && \str_starts_with($name, '@') && \is_scalar($replacement)) {
          $placeholders[$name] = (string) $replacement;
        }
      }
      $messages[$value] = [$level, \strtr($message, $placeholders)];
    }

    return $messages;
  }

}

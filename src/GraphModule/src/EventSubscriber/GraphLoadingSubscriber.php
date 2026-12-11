<?php

declare(strict_types=1);

namespace Drupal\graph\EventSubscriber;

use Dpi\Graph\Console\Command\AbstractGraphLoadCommand;
use Dpi\Graph\Console\Command\GraphBenchCommand;
use Drupal\graph\Cache\BufferedCacheBackend;
use Drupal\graph\Cache\GraphLoading;
use Drupal\graph\Command\GraphSeedCommand;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Enables the graph loading state while a graph load command runs.
 *
 * @internal
 */
final readonly class GraphLoadingSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a GraphLoadingSubscriber.
   *
   * @phpstan-param \Closure(): BufferedCacheBackend $formattedTextCache
   */
  public function __construct(
    private GraphLoading $loading,
    #[AutowireServiceClosure(BufferedCacheBackend::class)]
    private \Closure $formattedTextCache,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [
      ConsoleEvents::COMMAND => 'onCommand',
      ConsoleEvents::TERMINATE => 'onTerminate',
    ];
  }

  /**
   * Enables the loading state when a graph load command starts.
   */
  public function onCommand(ConsoleCommandEvent $event): void {
    $command = $event->getCommand();
    if (
        $command instanceof GraphSeedCommand ||
        $command instanceof AbstractGraphLoadCommand ||
        $command instanceof GraphBenchCommand
    ) {
      $this->loading->enable();
    }
  }

  /**
   * Writes the buffered filtered text and disables the loading state when a graph load command ends.
   */
  public function onTerminate(): void {
    if ($this->loading->isEnabled()) {
      ($this->formattedTextCache)()->write();
    }
    $this->loading->disable();
  }

}

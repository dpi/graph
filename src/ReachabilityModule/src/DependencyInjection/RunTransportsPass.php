<?php

declare(strict_types=1);

namespace Drupal\reachability\DependencyInjection;

use Drupal\reachability\Messenger\DispatchFetches\DispatchFetches;
use Drupal\reachability\Messenger\FetchMedia\FetchMedia;
use Drupal\reachability\Messenger\FetchUrl\FetchUrl;
use Drupal\reachability\Messenger\ReachabilitySchedule;
use Drupal\reachability\Messenger\SyncChangedUrls\SyncChangedUrls;
use Drupal\reachability\Messenger\SyncRequestedUrls\SyncRequestedUrls;
use Drupal\reachability\Messenger\SyncUrls\SyncUrls;
use Drupal\reachability\Run\ReachabilityRunCommand;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;
use Symfony\Component\Messenger\Transport\Sync\SyncTransport;

/**
 * Finds the transports the run command consumes, from the routing of the module's messages.
 *
 * The routes are resolved by Symfony's SendersLocator, as the bus resolves them: wildcards, parent classes, interfaces
 * and #[AsMessage] count. Runs after sm's and sm_config's passes, which put the routing on the senders locator.
 *
 * - The schedule's transport comes first, named as Symfony's AddScheduleMessengerPass names it.
 * - A transport routed to by its alias and by its service id is listed once.
 * - A synchronous transport, or a sender that is not a receiver, is skipped: a worker cannot consume it.
 *
 * @see ReachabilityRunCommand
 * @internal
 */
final class RunTransportsPass implements CompilerPassInterface {

  /**
   * The parameter of the transports, a list of transport names.
   */
  public const PARAMETER = 'reachability.run_transports';

  /**
   * The priority of the pass: after the passes of sm and sm_config, which have priority 1 and 0.
   */
  public const PRIORITY = -10;

  /**
   * The messages of the module that a worker may consume.
   */
  private const MESSAGES = [
    SyncUrls::class,
    SyncRequestedUrls::class,
    SyncChangedUrls::class,
    DispatchFetches::class,
    FetchUrl::class,
    FetchMedia::class,
  ];

  public function process(ContainerBuilder $container): void {
    $transports = ['scheduler_' . ReachabilitySchedule::NAME];
    if (!$container->hasDefinition('messenger.senders_locator')) {
      $container->setParameter(self::PARAMETER, $transports);
      return;
    }

    // Receiver service id by transport name: both the alias and the service id name a receiver.
    $receivers = [];
    foreach ($container->findTaggedServiceIds('messenger.receiver') as $id => $tags) {
      $receivers[$id] = $id;
      foreach ($tags as $tag) {
        if (\is_string($tag['alias'] ?? NULL)) {
          $receivers[$tag['alias']] = $id;
        }
      }
    }

    $routing = $container->getDefinition('messenger.senders_locator')->getArgument(0);
    \assert(\is_array($routing));
    /** @var array<string, list<string>> $routing */
    $locator = new SendersLocator($routing, self::anySender());

    $seen = [$receivers[$transports[0]] ?? $transports[0] => TRUE];
    foreach (self::MESSAGES as $class) {
      $message = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
      foreach ($locator->getSenders(new Envelope($message)) as $name => $sender) {
        $id = $receivers[$name] ?? NULL;
        if ($id === NULL || isset($seen[$id]) || self::isSynchronous($container, $id)) {
          continue;
        }
        $seen[$id] = TRUE;
        $transports[] = (string) $name;
      }
    }
    $container->setParameter(self::PARAMETER, $transports);
  }

  /**
   * Checks whether a transport handles its messages when sent, so has nothing to consume.
   */
  private static function isSynchronous(ContainerBuilder $container, string $id): bool {
    $definition = $container->findDefinition($id);
    $class = $definition->getClass();
    if ($class !== NULL && \is_a($class, SyncTransport::class, TRUE)) {
      return TRUE;
    }
    $dsn = $definition->getArguments()[0] ?? NULL;
    return \is_string($dsn) && \str_starts_with($dsn, 'sync://');
  }

  /**
   * Builds a senders locator that has every sender, so SendersLocator yields the name of each route.
   */
  private static function anySender(): ContainerInterface {
    return new class implements ContainerInterface {

      public function get(string $id): SenderInterface {
        return new class implements SenderInterface {

          public function send(Envelope $envelope): Envelope {
            return $envelope;
          }

        };
      }

      public function has(string $id): bool {
        return TRUE;
      }

    };
  }

}

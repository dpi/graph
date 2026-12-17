<?php

declare(strict_types=1);

namespace Drupal\reachability\Run;

use Drupal\reachability\DependencyInjection\RunTransportsPass;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

/**
 * Handles the messages that are due now, then stops.
 *
 * For a cron job, on a hosting platform that cannot keep a worker running. A long-lived worker
 * (messenger:consume) handles more, and handles each message as soon as the message is due.
 *
 * - Consumes the reachability schedule (a sync, and the dispatch of fetches)
 *   and each transport the site routes the module's messages to, such as the
 *   fetches, as one worker (RunTransportsPass). A message not routed to a
 *   transport is handled at once.
 * - Stops as soon as no transport has a message due. A URL due later, or a URL
 *   of a host that is not free yet, is fetched by a later run.
 *
 * @internal
 */
#[AsCommand(
    name: 'reachability:run',
    description: 'Handle what is due now, then stop: a sync of the URLs and the fetches of URLs, when due. For a cron job',
)]
final class ReachabilityRunCommand extends Command {

  /**
   * The receivers are keyed by transport name, and the transports consumed are in order.
   *
   * @phpstan-param list<string> $transports
   */
  public function __construct(
    #[Autowire(service: 'messenger.receiver_locator')]
    private readonly ContainerInterface $receivers,
    #[Autowire(param: RunTransportsPass::PARAMETER)]
    private readonly array $transports,
    #[Autowire(service: 'messenger.routable_message_bus')]
    private readonly MessageBusInterface $bus,
    private readonly EventDispatcherInterface $eventDispatcher,
    #[Autowire(service: 'logger.channel.reachability')]
    private readonly LoggerInterface $logger,
  ) {
    parent::__construct();
  }

  protected function configure(): void {
    $this->addOption('time-limit', 't', InputOption::VALUE_REQUIRED, 'Stop after this many seconds, even when more is due. The rest is handled by the next run. Default: no limit');
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $timeLimit = $input->getOption('time-limit');
    if ($timeLimit !== NULL && (!\is_numeric($timeLimit) || (int) $timeLimit < 1)) {
      $io->error('The time limit must be a number of seconds, 1 or more.');
      return self::INVALID;
    }

    $receivers = [];
    foreach ($this->transports as $name) {
      $receiver = $this->receivers->get($name);
      if (!$receiver instanceof ReceiverInterface) {
        $io->error(\sprintf('The %s transport does not exist.', $name));
        return self::FAILURE;
      }
      $receivers[$name] = $receiver;
    }

    $handled = 0;
    $failed = 0;
    $listeners = [
      WorkerRunningEvent::class => static function (WorkerRunningEvent $event): void {
        if ($event->isWorkerIdle()) {
          $event->getWorker()->stop();
        }
      },
      WorkerMessageHandledEvent::class => static function () use (&$handled): void {
        $handled++;
      },
      WorkerMessageFailedEvent::class => static function () use (&$failed): void {
        $failed++;
      },
    ];
    foreach ($listeners as $event => $listener) {
      $this->eventDispatcher->addListener($event, $listener);
    }
    try {
      (new Worker($receivers, $this->bus, $this->eventDispatcher, $this->logger))->run([
        'sleep' => 0,
        'time_limit' => $timeLimit === NULL ? NULL : (int) $timeLimit,
      ]);
    }
    finally {
      foreach ($listeners as $event => $listener) {
        $this->eventDispatcher->removeListener($event, $listener);
      }
    }

    $io->success(\sprintf('Handled %d messages, %d failed.', $handled, $failed));
    return self::SUCCESS;
  }

}

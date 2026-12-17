<?php

declare(strict_types=1);

namespace Drupal\reachability\Command;

use Drupal\reachability\Sync\NoGraphException;
use Drupal\reachability\Sync\UrlSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Syncs the URL table with the checked graph now, without the message bus.
 *
 * The command can fail when there is no graph, or when another sync is running.
 *
 * @internal
 */
#[AsCommand(
    name: 'reachability:sync',
    description: 'Sync the table of URLs of other sites with the graph now: add the URLs the graph links to and embeds, and remove the URLs the graph no longer has',
)]
final class ReachabilitySyncCommand extends Command {

  public function __construct(
    private readonly UrlSync $sync,
  ) {
    parent::__construct();
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    try {
      $result = $this->sync->sync();
    }
    catch (NoGraphException $e) {
      $io->error($e->getMessage());
      return self::FAILURE;
    }

    if ($result === NULL) {
      $io->error('Another sync is running.');
      return self::FAILURE;
    }
    $io->success(\sprintf('Synced the URLs of the %s graph: %d added, %d removed, %d with other origins, %d in all.', $result->graph, $result->added, $result->removed, $result->changed, $result->total()));
    return self::SUCCESS;
  }

}

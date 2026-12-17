<?php

declare(strict_types=1);

namespace Drupal\reachability\Command;

use Drupal\reachability\Sync\StateReset;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Clears the fetches, the fetch state and the schedule checkpoint, and with --urls the URL table.
 *
 * The command fails when a sync is running.
 *
 * @internal
 */
#[AsCommand(
    name: 'reachability:reset',
    description: 'Clear the fetches and the fetch state, so every URL is fetched again. With --urls, also empty the table of URLs, for the next sync to fill',
)]
final class ReachabilityResetCommand extends Command {

  public function __construct(
    private readonly StateReset $reset,
  ) {
    parent::__construct();
  }

  protected function configure(): void {
    $this->addOption('urls', NULL, InputOption::VALUE_NONE, 'Also empty the table of URLs and their origins');
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $urls = (bool) $input->getOption('urls');
    $question = $urls
      ? 'Remove the fetches, the fetch state and the URLs?'
      : 'Remove the fetches and the fetch state?';
    if (!$io->confirm($question)) {
      $io->warning('Nothing was reset.');
      return self::SUCCESS;
    }

    $due = $this->reset->reset($urls);
    if ($due === NULL) {
      $io->error('A sync is running.');
      return self::FAILURE;
    }
    $io->success($urls
      ? 'Removed the fetches, the fetch state and the URLs. Run reachability:sync to add the URLs again.'
      : \sprintf('Removed the fetches and the fetch state. %d fetches are due now.', $due));
    return self::SUCCESS;
  }

}

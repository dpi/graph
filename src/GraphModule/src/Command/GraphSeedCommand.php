<?php

declare(strict_types=1);

namespace Drupal\graph\Command;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Console;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\Event\GraphSeededEvent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Seeds each configured graph, or the graph named.
 *
 * The graphs are configured on the Graphs page (Graph). Each graph is seeded into the connection and namespace of the
 * graph by `graph:load` (DrupalGraphLoadCommand), which loads any source into any connection. The sources of a graph
 * are loaded in one load, one after another. Each source is merged into what the previous sources wrote.
 *
 * Each graph is emptied first, unless `--no-reset` is given. Then the load merges into the existing graph.
 *
 * The loads of every graph are reported together (LoadReport), with a row per source, grouped by graph. A graph without
 * sources is skipped. The command fails when there is no graph to seed, or when the load of a graph fails. The other
 * graphs are still seeded.
 *
 * A GraphSeededEvent is dispatched after the load of each graph.
 *
 * @internal
 */
#[AsCommand(
    name: 'graph:seed',
    description: 'Create the schema and load each graph the site configures (the Graphs page), or the one named, with the graph\'s sources',
)]
final class GraphSeedCommand extends Command {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Bridge\Command\DrupalGraphLoadCommand $load,
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {
    parent::__construct();
  }

  protected function configure(): void {
    $this
      ->addArgument(name: 'graph', mode: InputArgument::OPTIONAL, description: 'Seed only this graph, by id; default: every graph, one after another')
      ->addOption(name: 'reset', shortcut: NULL, mode: InputOption::VALUE_NEGATABLE, description: 'Empty each graph first; --no-reset merges each load into what the graph has', default: TRUE)
      ->addOption(name: 'logs', shortcut: NULL, mode: InputOption::VALUE_NONE, description: 'Show the log messages written while loading below the progress bars, as graph:load --logs');
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $graphs = $this->entityTypeManager->getStorage('graph')->loadMultiple();
    $id = $input->getArgument('graph');
    if (\is_string($id) && $id !== '') {
      if (!isset($graphs[$id])) {
        $io->error(\sprintf('There is no graph %s: %s', \var_export($id, TRUE), $graphs === [] ? 'none are configured' : \implode(', ', \array_keys($graphs))));
        return self::INVALID;
      }
      $graphs = [$id => $graphs[$id]];
    }
    if ($graphs === []) {
      $io->error('No graphs are configured: add one on the Graphs page (/admin/config/graph/graphs), or load a source into a connection with graph:load.');
      return self::FAILURE;
    }

    $results = [];
    foreach ($graphs as $graph) {
      \assert($graph instanceof Graph);
      $id = (string) $graph->id();
      if ($graph->sources() === []) {
        $results[] = new Console\Load\LoadResult(source: NULL, connection: $graph->connection(), namespace: $graph->namespace(), graph: $id);
        continue;
      }

      // One load of every source. Each source adds to what the previous sources wrote. The graph is emptied first,
      // unless --no-reset is given.
      $reset = $input->getOption('reset') === TRUE;
      $load = new ArrayInput([
          'connection' => $graph->connection(),
              '--source' => $graph->sources(),
              '--reset' => $reset,
              '--logs' => $input->getOption('logs') === TRUE,
          ] + ($graph->namespace() === NULL ? [] : ['--namespace' => $graph->namespace()])
      );
      $load->setInteractive(FALSE);
      try {
        $loaded = $this->load->load($load, $output);
      }
      catch (\Throwable $e) {
        $loaded = [new Console\Load\LoadResult(source: NULL, connection: $graph->connection(), namespace: $graph->namespace(), error: $e->getMessage())];
      }
      foreach ($loaded as $result) {
        $results[] = $result->inGraph($id);
      }
      $this->eventDispatcher->dispatch(new GraphSeededEvent(
        graph: $graph,
        reset: $reset,
        succeeded: !\array_any($loaded, static fn(Console\Load\LoadResult $result): bool => $result->failed()),
      ));
    }

    return Console\Load\LoadReport::render($io, $results) ? self::SUCCESS : self::FAILURE;
  }

}

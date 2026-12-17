<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Command;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Console;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\Core\Command\DrupalConsoleLogger;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @internal
 */
#[AsCommand(
    name: 'graph:load',
    description: 'Create the schema and load the site sources, or the sources named, into every graph connection, or just the one named',
)]
final class DrupalGraphLoadCommand extends Console\Command\AbstractGraphLoadCommand
{
    public function __construct(
        DependencyInjection\GraphAdapterLocator $graphAdapters,
        private readonly DependencyInjection\GraphSourceLocator $graphSources,
        private readonly DrupalConsoleLogger $consoleLogger,
        private readonly Bridge\Source\EntityGraphDispatcherLocator $dispatchers,
    ) {
        parent::__construct($graphAdapters);
    }

    protected function configure(): void
    {
        parent::configure();
        $this
            ->addOption('source', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, sprintf('The source to load (repeatable; each source is merged into the graph loaded so far): %s. Default: the site sources (%s). --entity-type and --chunk apply to %s', implode(', ', $this->graphSources->names()), implode(', ', $this->siteSources()), Source\AsGraphSource::nameOf(Bridge\Source\EntityGraphSource::class)))
            ->addOption('entity-type', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'An entity type to load (repeatable). Default: all content entity types')
            ->addOption('chunk', null, InputOption::VALUE_REQUIRED, 'The number of entities to load at a time', (string) Bridge\Source\EntityGraphSource::DEFAULT_CHUNK);
    }

    /**
     * Gets the first source from sources().
     */
    protected function source(InputInterface $input): Source\GraphSourceInterface
    {
        return $this->sources($input)[0];
    }

    /**
     * Gets the sources to load, in the order named with --source.
     *
     * Without --source, returns the site sources from siteSources(). The entity
     * source is configured with --entity-type and --chunk.
     *
     * @return non-empty-list<Source\GraphSourceInterface>
     *
     * @throws \InvalidArgumentException
     *   when a name does not match a source, or when no --source is given and
     *   the site has no sources, or when --chunk is not a number of at least 1
     */
    protected function sources(InputInterface $input): array
    {
        // A single name is a string, not an array, when the input is built in
        // code.
        $names = $input->getOption('source');
        $names = is_string($names) ? [$names] : array_filter(is_array($names) ? $names : [], is_string(...)) |> array_values(...);
        $names = [] === $names ? $this->siteSources() : $names;
        if ([] === $names) {
            throw new \InvalidArgumentException('The site has no manifest sources to load. Name a source with --source.');
        }
        /** @var list<string> $types */
        $types = $input->getOption('entity-type');
        $chunk = $input->getOption('chunk');
        $chunk = is_numeric($chunk) ? (int) $chunk : 0;
        if ($chunk < 1) {
            throw new \InvalidArgumentException('The --chunk option must be a number of at least 1.');
        }

        return array_map(static fn (Source\GraphSourceInterface $source): Source\GraphSourceInterface => $source instanceof Bridge\Source\EntityGraphSource
            ? $source->withEntityTypes([] === $types ? null : $types)->withChunkSize($chunk)
            : $source, array_map(fn (string $name): Source\GraphSourceInterface => DependencyInjection\SourceFinder::find($this->graphSources, $name), $names));
    }

    /**
     * Gets the names of the site sources.
     *
     * A site source implements ManifestSourceInterface. Examples: the files on
     * disk, content, menus, block layout and file usage. Demo data, generated
     * graphs and copies of another connection are not site sources.
     *
     * @return list<string>
     */
    private function siteSources(): array
    {
        return array_filter($this->graphSources->names(), fn (string $name): bool => DependencyInjection\SourceFinder::find($this->graphSources, $name) instanceof Sync\ManifestSourceInterface)
            |> array_values(...);
    }

    /**
     * Runs the load with the event dispatcher of the namespace.
     *
     * EntityGraphDispatcherLocator makes the namespace dispatcher current, so the
     * listeners enabled for the namespace add data to the content entities.
     */
    protected function loadInto(string $connection, ?string $namespace, \Closure $load): Source\Loaded
    {
        return $this->dispatchers->in($connection, $namespace, $load);
    }

    protected function routesLogs(): bool
    {
        return true;
    }

    protected function logTo(?OutputInterface $logs): void
    {
        $this->consoleLogger->setLogger(null === $logs ? new NullLogger() : new ConsoleLogger($logs, DrupalConsoleLogger::verbosityLevelMap()));
    }

    /**
     * Sends the log messages back to the error output.
     *
     * The error output is where `dr` sends log messages when a command starts
     * (ConsoleSubscriber).
     */
    protected function restoreLogs(OutputInterface $output): void
    {
        $this->consoleLogger->setLogger(new ConsoleLogger($output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output, DrupalConsoleLogger::verbosityLevelMap()));
    }

    /**
     * Lists the number of entities loaded for each entity type, largest first.
     *
     * Entity types with no entities are listed only when $verbose is true.
     */
    protected function notes(Source\GraphSourceInterface $source, bool $verbose): array
    {
        if (!$source instanceof Bridge\Source\EntityGraphSource) {
            return [];
        }
        $counts = $source->counts();
        arsort($counts);
        $counts = $verbose ? $counts : array_filter($counts);

        return ['Entities' => [] === $counts ? 'none' : implode(', ', array_map(static fn (string $type, int $count): string => "{$type} {$count}", array_keys($counts), $counts))];
    }
}

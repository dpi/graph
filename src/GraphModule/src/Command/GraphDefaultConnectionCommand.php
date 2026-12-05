<?php

declare(strict_types=1);

namespace Drupal\graph\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphNamespaces;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Updates Configuration with a new default connection, and optionally the connection namespace.
 *
 * When graph.default (settings.php or a services.yml) sets the default to another connection, the choice is still
 * saved but has no effect. The command then warns and fails, so a script does not treat the choice as done.
 *
 * @internal
 */
#[AsCommand(
    name: 'graph:default-connection',
    description: 'Choose the default graph connection, by name, as the Settings page does, and optionally its namespace',
)]
final class GraphDefaultConnectionCommand extends Command {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly GraphConnections $connections,
    private readonly GraphNamespaces $namespaces,
    #[Autowire('%graph.default_connection%')]
    private readonly ?string $default = NULL,
    #[Autowire('%graph.default_set_by_parameter%')]
    private readonly bool $defaultSetByParameter = FALSE,
  ) {
    parent::__construct();
  }

  protected function configure(): void {
    \implode(', ', $this->connections->names())
        |> (static fn($x) => \sprintf('The connection: %s', $x))
        |> (fn($x) => $this->addArgument('connection', InputArgument::REQUIRED, $x));
    $this->addArgument('namespace', InputArgument::OPTIONAL, "The connection's namespace: '' for the default (none, or its DSN's); left as it is when not given");
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $name = $input->getArgument('connection');
    if (!\is_string($name) || !\in_array($name, $this->connections->names(), TRUE)) {
      $io->error(\sprintf('There is no connection %s: %s', \var_export($name, TRUE), \implode(', ', $this->connections->names())));
      return self::INVALID;
    }

    $namespace = $input->getArgument('namespace');
    if (\is_string($namespace) && $namespace !== '' && $this->namespaces->accepts($name, $namespace) === FALSE) {
      $io->error(\sprintf('%s is not a namespace the %s connection accepts.', \var_export($namespace, TRUE), $name));
      return self::INVALID;
    }

    $config = $this->configFactory->getEditable('graph.settings')->set('default-connection', $name);
    if (\is_string($namespace)) {
      $namespaces = $config->get('connection-namespaces');
      $namespaces = \is_array($namespaces) ? $namespaces : [];
      if ($namespace === '') {
        unset($namespaces[$name]);
      }
      else {
        $namespaces[$name] = $namespace;
      }
      $config->set('connection-namespaces', $namespaces);
    }
    $config->save();

    // When graph.default sets this same connection, the namespace is used anyway.
    if ($this->defaultSetByParameter && $name !== $this->default) {
      $io->warning(\sprintf('%s was chosen as the default, but graph.default in settings.php or a services.yml sets it to %s, which is used instead.', $name, $this->default ?? $this->connections->names()[0]));
      return self::FAILURE;
    }

    $namespaces = $config->get('connection-namespaces');
    $chosen = \is_array($namespaces) && \is_string($namespaces[$name] ?? NULL) ? $namespaces[$name] : NULL;
    $io->success($chosen === NULL ? \sprintf('%s is the default connection.', $name) : \sprintf('%s is the default connection, in the namespace %s.', $name, $chosen));
    return self::SUCCESS;
  }

}

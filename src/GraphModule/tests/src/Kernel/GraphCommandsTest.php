<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal\Command\DrupalGraphLoadCommand;
use Dpi\Graph\Console\Command\GraphBenchCommand;
use Dpi\Graph\Console\Command\GraphResetCommand;
use Drupal\graph\Command\GraphDefaultConnectionCommand;
use Drupal\graph\Command\GraphSeedCommand;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;

/**
 * Tests that the console commands of the module are discovered.
 *
 * The commands in src/Command are found by their #[AsCommand] attribute, without a service definition. The commands of
 * the bridge and of dpi/graph-console are defined by DrupalServiceRegistrar.
 */
#[CoversClass(GraphSeedCommand::class)]
#[CoversClass(GraphDefaultConnectionCommand::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphCommandsTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  /**
   * Tests that each command is in the command loader of the console, by name, and can be built.
   *
   * The loader wraps a command with a name and a description in #[AsCommand] in a LazyCommand, which builds the command
   * service when the command is run. A command without a description is built to be listed, and shows no description.
   */
  public function testDiscovered(): void {
    $loader = $this->container->get('console.command_loader');
    self::assertInstanceOf(CommandLoaderInterface::class, $loader);

    foreach ([
      'graph:seed' => GraphSeedCommand::class,
      'graph:default-connection' => GraphDefaultConnectionCommand::class,
      'graph:load' => DrupalGraphLoadCommand::class,
      'graph:bench' => GraphBenchCommand::class,
      'graph:reset' => GraphResetCommand::class,
    ] as $name => $class) {
      self::assertTrue($loader->has($name), $name);
      $command = $loader->get($name);
      self::assertInstanceOf(LazyCommand::class, $command, $name);
      self::assertInstanceOf($class, $command->getCommand(), $name);
    }
  }

}

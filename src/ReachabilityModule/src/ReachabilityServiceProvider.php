<?php

declare(strict_types=1);

namespace Drupal\reachability;

use Drupal\Core\Config\BootstrapConfigStorageFactory;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Drupal\Core\DependencyInjection\ServiceProviderInterface;
use Drupal\reachability\DependencyInjection\RunTransportsPass;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Run\ReachabilityRunCommand;
use Drupal\reachability\Ui\ReachabilityUiPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;

/**
 * Registers the UI, the enabled reports and the run command.
 *
 * These settings are read from the bootstrap config storage as the container is built:
 * - whether the UI is enabled.
 * - the enabled reports (ReachabilityReport::ENABLED).
 * - whether the run command is available.
 *
 * Saving any of these settings rebuilds the container (ReportsSubscriber).
 *
 * ReachabilityUiPass removes the UI services when the UI is disabled. With the UI disabled, the module syncs and
 * fetches the URLs, and has the settings page and the commands.
 *
 * The run command is removed unless the run-command setting is TRUE.
 *
 * @internal
 */
final class ReachabilityServiceProvider implements ServiceProviderInterface, ServiceModifierInterface {

  /**
   * The container parameter of whether the run command is available.
   */
  public const RUN_COMMAND = 'reachability.run_command';

  public function register(ContainerBuilder $container): void {
    // The UI. The UI services are removed or registered after the graph module registers the graph UI services
    // (priority 10), before the core passes collect tagged services and hooks, and before Pinto collects theme objects
    // (priority 0). The UI hooks are registered after the core HookCollectorPass collects the hooks.
    $container->addCompilerPass(ReachabilityUiPass::services(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
    $container->addCompilerPass(ReachabilityUiPass::hooks(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
    $container->addCompilerPass(new RunTransportsPass(), priority: RunTransportsPass::PRIORITY);
    $container->setParameter(ReachabilityReport::ENABLED, ReachabilityReport::enabledBySettings(self::settings()));
    $container->setParameter(self::RUN_COMMAND, self::fromConfig('run-command') === TRUE);
  }

  public function alter(ContainerBuilder $container): void {
    if ($container->getParameter(self::RUN_COMMAND) !== TRUE) {
      $container->removeDefinition(ReachabilityRunCommand::class);
    }
  }

  /**
   * Gets a value from reachability.settings, as saved on the settings page.
   *
   * NULL is returned when there is no config yet, for example while installing.
   */
  public static function fromConfig(string $key): mixed {
    $settings = self::settings();

    return \is_array($settings) ? $settings[$key] ?? NULL : NULL;
  }

  /**
   * Reads reachability.settings from the bootstrap config storage.
   *
   * @return mixed
   *   The config, or NULL when there is no config storage yet, for example while installing.
   */
  private static function settings(): mixed {
    try {
      return BootstrapConfigStorageFactory::get()->read('reachability.settings');
    }
    catch (\Exception) {
      return NULL;
    }
  }

}

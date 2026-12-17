<?php

declare(strict_types=1);

namespace Drupal\reachability\EventSubscriber;

use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\DrupalKernelInterface;
use Drupal\Core\Installer\InstallerKernel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rebuilds the container, the routes, the menu links and the tabs when the reports or the run-command setting changes.
 *
 * @internal
 */
final readonly class ReportsSubscriber implements EventSubscriberInterface {

  public function __construct(
    private DrupalKernelInterface $kernel,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => 'onSave'];
  }

  public function onSave(ConfigCrudEvent $event): void {
    // The installer rebuilds the container when it finishes. Rebuilding it before breaks the theme install.
    if (InstallerKernel::installationAttempted()) {
      return;
    }

    $config = $event->getConfig();
    // While installing, the module install rebuilds the container and the routes.
    if ($config->getName() === 'reachability.settings' && !$config->isNew() && ($event->isChanged('reports') || $event->isChanged('run-command'))) {
      $this->kernel->rebuildContainer();
      $container = $this->kernel->getContainer();
      $container->get('router.builder')->rebuild();
      $container->get('plugin.manager.menu.link')->rebuild();
      $container->get('plugin.manager.menu.local_task')->clearCachedDefinitions();
    }
  }

}

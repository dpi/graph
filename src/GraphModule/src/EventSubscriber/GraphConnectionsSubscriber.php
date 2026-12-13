<?php

declare(strict_types=1);

namespace Drupal\graph\EventSubscriber;

use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\DrupalKernelInterface;
use Drupal\Core\Installer\InstallerKernel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rebuilds the container when a setting built into the container changes.
 *
 * @internal
 */
final readonly class GraphConnectionsSubscriber implements EventSubscriberInterface {

  public function __construct(
    private DrupalKernelInterface $kernel,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => 'onSave', ConfigEvents::DELETE => 'onSave'];
  }

  public function onSave(ConfigCrudEvent $event): void {
    // The installer rebuilds the container when it finishes. Invalidating it before breaks the theme install.
    if (InstallerKernel::installationAttempted()) {
      return;
    }
    $config = $event->getConfig();
    // The features, connection or namespace of a graph decide the features enabled for each graph namespace. Adding or
    // deleting a graph changes all three.
    if (\str_starts_with($config->getName(), 'graph.graph.')) {
      if ($event->isChanged('listeners') || $event->isChanged('connection') || $event->isChanged('namespace')) {
        $this->kernel->invalidateContainer();
      }
      return;
    }
    if ($config->getName() !== 'graph.settings') {
      return;
    }
    // While installing, the module install rebuilds the container and the routes.
    if (!$config->isNew() && $event->isChanged('ui')) {
      $this->kernel->rebuildContainer();
      $this->kernel->getContainer()->get('router.builder')->rebuild();
    }
    elseif ($config->isNew() || $event->isChanged('default-graph') || $event->isChanged('default-connection') || $event->isChanged('connection-namespaces')) {
      $this->kernel->invalidateContainer();
    }
  }

}

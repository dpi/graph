<?php

declare(strict_types=1);

namespace Drupal\auditfiles\EventSubscriber;

use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\DrupalKernelInterface;
use Drupal\Core\Installer\InstallerKernel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rebuilds the container when the audited graph or the enabled reports change.
 *
 * The container is invalidated when the audited graph changes, however the config is saved. The audited graph
 * changes when the `graph` setting of auditfiles.settings changes, or when the `connection`, `namespace` or `sources`
 * of a graph change.
 *
 * When a report is enabled or disabled, the container is rebuilt at once, then the routes and menu links. The routes
 * are rebuilt by the container services. An invalidated container keeps the old services until the next request, so
 * invalidating is not enough.
 *
 * @internal
 */
final readonly class AuditedGraphSubscriber implements EventSubscriberInterface {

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
    $name = $config->getName();
    // While installing, the module install rebuilds the container and the routes.
    if ($name === 'auditfiles.settings' && !$config->isNew() && $event->isChanged('reports')) {
      $this->kernel->rebuildContainer();
      $this->kernel->getContainer()->get('router.builder')->rebuild();
    }
    elseif ($name === 'auditfiles.settings' && $event->isChanged('graph')) {
      $this->kernel->invalidateContainer();
    }
    // Adding or deleting a graph changes each of these keys. The graph may be the audited graph.
    elseif (\str_starts_with($name, 'graph.graph.') && ($event->isChanged('connection') || $event->isChanged('namespace') || $event->isChanged('sources'))) {
      $this->kernel->invalidateContainer();
    }
  }

}

<?php

declare(strict_types=1);

namespace Drupal\graph\EventSubscriber;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Clears the values the entity source reads once, when the config changes.
 *
 * @internal
 */
final readonly class SourceCachesSubscriber implements EventSubscriberInterface {

  public function __construct(
    private Bridge\Url\SiteUrls $urls,
    private Bridge\Field\ReferenceMap $references,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => 'onSave', ConfigEvents::DELETE => 'onSave'];
  }

  public function onSave(ConfigCrudEvent $event): void {
    $name = $event->getConfig()->getName();
    if (\in_array($name, ['language.negotiation', 'graph.settings'], TRUE)) {
      $this->urls->reset();
    }
    if (\str_starts_with($name, 'field.field.') || \str_starts_with($name, 'field.storage.') || \str_starts_with($name, 'core.base_field_override.')) {
      $this->references->reset();
    }
  }

}

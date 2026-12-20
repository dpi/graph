<?php

declare(strict_types=1);

namespace Drupal\graph\EventSubscriber;

use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\graph\Ui\Pinto as UiPinto;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use function Safe\preg_replace;

/**
 * Prepares the response when the map or the revision control loads the graph page of a node in place.
 *
 * @internal
 */
final readonly class GraphMapSoftNavigationSubscriber implements EventSubscriberInterface {

  public function __construct(
    private KillSwitch $pageCacheKillSwitch,
  ) {
  }

  public static function getSubscribedEvents(): array {
    // After the HTML response is rendered (HtmlResponseSubscriber).
    return [KernelEvents::RESPONSE => ['onResponse', -10]];
  }

  public function onResponse(ResponseEvent $event): void {
    $mode = $event->getRequest()->headers->get(UiPinto\GraphMap::HEADER);
    if (!$event->isMainRequest() || $mode === NULL) {
      return;
    }
    $this->pageCacheKillSwitch->trigger();
    $response = $event->getResponse();
    // A redirect is followed, as the page of an entity node redirects to the entity's Graph tab.
    if ($response->isRedirection()) {
      return;
    }
    $content = $response->getContent();
    $needsMap = $mode !== UiPinto\RevisionControl\RevisionControl::HEADER_VALUE;
    if (!$response->isSuccessful() || !\is_string($content) || ($needsMap && !\str_contains($content, UiPinto\GraphMap::NEXT))) {
      $event->setResponse(new Response('', headers: ['HX-Redirect' => $event->getRequest()->getUri()]));
      return;
    }
    $response->setContent(preg_replace('~<noscript\b[^>]*>.*?</noscript>~is', '', $content));
  }

}

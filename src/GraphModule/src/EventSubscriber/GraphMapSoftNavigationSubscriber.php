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
 * Prepares the response to a node's graph page that the map opens in place (soft navigation).
 *
 * A page without the map, such as one whose map the user may not view, or a failed request, loads as a new page
 * (HX-Redirect). The <noscript> elements are taken out of the page: core's htmx integration reads the page with scripts
 * disabled, so would load the stylesheets in them, such as a dropbutton's noscript stylesheet.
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
    if (!$event->isMainRequest() || $event->getRequest()->headers->get(UiPinto\GraphMap::HEADER) === NULL) {
      return;
    }
    $this->pageCacheKillSwitch->trigger();
    $response = $event->getResponse();
    // A redirect is followed, as the page of an entity node redirects to the entity's Graph tab.
    if ($response->isRedirection()) {
      return;
    }
    $content = $response->getContent();
    if (!$response->isSuccessful() || !\is_string($content) || !\str_contains($content, UiPinto\GraphMap::NEXT)) {
      $event->setResponse(new Response('', headers: ['HX-Redirect' => $event->getRequest()->getUri()]));
      return;
    }
    $response->setContent(preg_replace('~<noscript\b[^>]*>.*?</noscript>~is', '', $content));
  }

}

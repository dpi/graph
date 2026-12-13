<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\graph\EventSubscriber\GraphMapSoftNavigationSubscriber;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the response to a node's graph page that the map opens in place.
 */
#[CoversClass(GraphMapSoftNavigationSubscriber::class)]
#[Group('graph')]
final class GraphMapSoftNavigationSubscriberTest extends UnitTestCase {

  /**
   * Tests that a page with the map is kept, without its <noscript> elements.
   */
  public function testPage(): void {
    $response = $this->respond(new Response('<div><noscript><link rel="stylesheet" href="a.css"></noscript><template ' . UiPinto\GraphMap::NEXT . '></template></div>'));
    self::assertSame(200, $response->getStatusCode());
    self::assertFalse($response->headers->has('HX-Redirect'));
    self::assertSame('<div><template ' . UiPinto\GraphMap::NEXT . '></template></div>', $response->getContent());
  }

  /**
   * Tests that a page without the map, or a failed request, loads as a new page.
   */
  public function testNewPage(): void {
    foreach ([new Response('<div></div>'), new Response('<div ' . UiPinto\GraphMap::NEXT . '></div>', 403)] as $response) {
      $response = $this->respond($response);
      self::assertSame('http://localhost/node/1/graph', $response->headers->get('HX-Redirect'));
      self::assertSame('', $response->getContent());
    }
  }

  /**
   * Tests that a redirect is followed, and that a request without the header is left alone.
   */
  public function testUnchanged(): void {
    $redirect = new RedirectResponse('/node/1/graph');
    self::assertSame($redirect, $this->respond($redirect));
    $page = new Response('<div></div>');
    self::assertSame($page, $this->respond($page, FALSE));
    self::assertSame('<div></div>', $page->getContent());
  }

  /**
   * Sends a response to a request for a node's graph page through the subscriber.
   */
  private function respond(Response $response, bool $fromMap = TRUE): Response {
    $request = Request::create('/node/1/graph');
    if ($fromMap) {
      $request->headers->set(UiPinto\GraphMap::HEADER, 'soft');
    }
    $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);
    (new GraphMapSoftNavigationSubscriber(new KillSwitch()))->onResponse($event);
    return $event->getResponse();
  }

}

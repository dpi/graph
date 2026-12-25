<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Node\NodeInterface;
use Drupal\Core\Url;
use Drupal\reachability\Url\GraphUrls;

/**
 * An origin of a URL in a report: where the site uses the URL, such as the page that links to the URL.
 *
 * @internal
 */
final readonly class Origin {

  /**
   * @param string $id
   *   The graph node id of the origin, such as `drupal:entity:node:34`.
   * @param string $label
   *   The label of the entity of the origin, or the node id when the origin is not an entity that exists.
   * @param \Drupal\Core\Url|null $url
   *   The page of the entity, or NULL when the entity has no page, such as a paragraph.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the origin node, or NULL when the site has no graph page.
   * @param \Dpi\Graph\Node\NodeInterface|null $node
   *   The node of the entity of the origin, or NULL when the origin is not a content entity that exists.
   */
  public function __construct(
    public string $id,
    public string $label,
    public ?Url $url,
    public ?Url $graph,
    public ?NodeInterface $node = NULL,
  ) {
  }

  /**
   * Checks whether the origin is a media item.
   *
   * An origin of the Media report that is not a media item uses the URL as media without a media item. An example is
   * a page with the video in a video embed field.
   */
  public function isMediaItem(): bool {
    return NodeId::of($this->id) |> GraphUrls::isMediaItem(...);
  }

}

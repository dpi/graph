<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node\NodeWithProps;

/**
 * A group of the uses of a URL in the Used by table of a report.
 *
 * The uses of a group are the uses of one node, the subject. The subject is the remote node of the URL, or a media
 * item of the URL.
 *
 * @internal
 */
final readonly class UrlUseGroup {

  /**
   * @param \Dpi\Graph\Node\NodeWithProps $subject
   *   The node that the uses are of. The path of each use ends at the subject.
   * @param bool $mediaItem
   *   Whether the subject is a media item of the URL.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\UsageResult $uses
   *   What uses the subject.
   */
  private function __construct(
    public NodeWithProps $subject,
    public bool $mediaItem,
    public Bridge\Usage\UsageResult $uses,
  ) {
  }

  /**
   * Creates the group of what uses the URL without a media item.
   */
  public static function ofUrl(NodeWithProps $remote, Bridge\Usage\UsageResult $uses): self {
    return new self(
      subject: $remote,
      mediaItem: FALSE,
      uses: $uses,
    );
  }

  /**
   * Creates the group of what uses a media item of the URL.
   */
  public static function ofMediaItem(NodeWithProps $mediaItem, Bridge\Usage\UsageResult $uses): self {
    return new self(
      subject: $mediaItem,
      mediaItem: TRUE,
      uses: $uses,
    );
  }

}

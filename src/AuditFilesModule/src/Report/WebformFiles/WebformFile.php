<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\WebformFiles;

use Drupal\Core\Url;

/**
 * A file uploaded with a webform submission (WebformFiles).
 *
 * @internal
 */
final readonly class WebformFile {

  /**
   * @param string $fileId
   *   The file entity id.
   * @param string $label
   *   The file entity label, or the file entity id without a label.
   * @param string $uri
   *   The file entity `uri`. Empty when the file entity has no `uri`.
   * @param \Drupal\Core\Url|null $url
   *   The file URL, when the user can download the file (EntityPages::view()).
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file entity. NULL when the graph page route does not exist (FileNodes::graph()).
   * @param string $webform
   *   The webform label, or the webform id when the webform no longer exists.
   * @param \Drupal\Core\Url|null $webformUrl
   *   The webform page. NULL when the webform no longer exists.
   * @param string $submission
   *   The submission label, or "Submission" and the id when the user cannot view the submission.
   * @param \Drupal\Core\Url|null $submissionUrl
   *   The submission page. NULL when the user cannot view the submission.
   * @param \Drupal\Core\Url|null $submissionGraph
   *   The graph page of the submission. NULL when the graph page route does not exist.
   * @param string $owner
   *   The name of the user who made the submission, "Anonymous" for a visitor, or "User" and the id when the user
   *   cannot view the account.
   * @param \Drupal\Core\Url|null $ownerUrl
   *   The account page of the owner. NULL for a visitor, or when the user cannot view the account.
   * @param string $element
   *   The title of the webform element the file was uploaded to, or the element key without a title.
   * @param string $elementKey
   *   The element key, the `field` of the edge from the submission to the file. Comma separated when the file is in
   *   several elements.
   */
  public function __construct(
    public string $fileId,
    public string $label,
    public string $uri,
    public ?Url $url,
    public ?Url $graph,
    public string $webform,
    public ?Url $webformUrl,
    public string $submission,
    public ?Url $submissionUrl,
    public ?Url $submissionGraph,
    public string $owner,
    public ?Url $ownerUrl,
    public string $element,
    public string $elementKey,
  ) {
  }

}

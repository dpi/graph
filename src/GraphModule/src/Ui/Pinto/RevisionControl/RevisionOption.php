<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto\RevisionControl;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\graph\Ui\Pinto as UiPinto;

/**
 * An option of the revision control of the Graph tab, such as Past.
 *
 * @internal
 */
final readonly class RevisionOption {

  /**
   * @param \Dpi\Graph\Bridge\Drupal\Revision\RevisionState $state
   *   The revision state of the option.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the state, such as Current.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   A sentence about the state, shown as the tooltip of the option.
   * @param string $url
   *   The URL of the tab in the state.
   * @param bool $current
   *   Whether the tab shows the state.
   * @param bool $available
   *   Whether the state applies to the node. The description of an unavailable state says why.
   * @param \Drupal\Core\Template\Attribute $htmx
   *   The htmx attributes that make the link swap the tab in place.
   */
  private function __construct(
    public Bridge\Revision\RevisionState $state,
    public TranslatableMarkup $label,
    public TranslatableMarkup $description,
    public string $url,
    public bool $current,
    public bool $available,
    public Attribute $htmx,
  ) {
  }

  /**
   * Builds the option of a state, which links to $url.
   */
  public static function create(Bridge\Revision\RevisionState $state, Url $url, bool $current, bool $available): self {
    return new self(
      state: $state,
      label: GraphRevisions::label($state),
      description: $available ? GraphRevisions::description($state) : GraphRevisions::unavailable($state),
      url: $url->toString(),
      current: $current,
      available: $available,
      htmx: self::htmx($url),
    );
  }

  /**
   * Builds the htmx attributes that make a link swap the tab in place.
   */
  private static function htmx(Url $url): Attribute {
    return (new Htmx())
      ->get($url)
      ->onlyMainContent()
      ->select('#' . UiPinto\GraphTab::HTML_ID)
      ->target('#' . UiPinto\GraphTab::HTML_ID)
      ->swap('outerHTML')
      ->pushUrl(TRUE)
      ->sync('this:replace')
      ->indicator('#' . UiPinto\GraphTab::HTML_ID)
      ->headers([UiPinto\GraphMap::HEADER => RevisionControl::HEADER_VALUE])
      ->getAttributes();
  }

}

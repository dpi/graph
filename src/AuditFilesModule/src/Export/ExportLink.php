<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export;

use Drupal\Core\Url;

/**
 * A value in an export row that links to a page of the site.
 *
 * For example, a file label links to the graph page of the file. A format that supports links, such as XLSX, links
 * the value (ExportTable). A format without links, such as CSV, writes the text only.
 *
 * @internal
 */
final readonly class ExportLink {

  /**
   * @param string|int $text
   *   The value.
   * @param \Drupal\Core\Url $url
   *   The page the value links to.
   */
  public function __construct(
    public string|int $text,
    public Url $url,
  ) {
  }

  /**
   * Links a value to the first page that is not NULL.
   *
   * A report page links a cell in the same way. The first page is the page of the cell, such as the file URL. The next
   * page is the graph page of the node. Without a page, the value is returned without a link.
   *
   * @param string|int|null $text
   *   The value, or NULL for none.
   * @param \Drupal\Core\Url|null ...$urls
   *   The pages, in order of preference.
   */
  public static function of(string|int|null $text, ?Url ...$urls): self|string|int|null {
    foreach ($urls as $url) {
      if ($url !== NULL && $text !== NULL) {
        return new self(
          text: $text,
          url: $url,
        );
      }
    }

    return $text;
  }

  /**
   * Gets the absolute URL of the link, for an exported file opened outside the site.
   */
  public function href(): string {
    return (clone $this->url)->setAbsolute()->toString(TRUE)->getGeneratedUrl();
  }

}

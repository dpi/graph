<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The class of the last fetch status of a URL, such as a success (2xx), or no fetch yet.
 *
 * The value is the URL query value of the status filter (UrlFilter), such as `4xx`.
 *
 * @internal
 */
enum FetchStatus: string {

  case NotFetched = 'not-fetched';
  case NoResponse = 'no-response';
  case Informational = '1xx';
  case Success = '2xx';
  case Redirect = '3xx';
  case ClientError = '4xx';
  case ServerError = '5xx';

  /**
   * Gets the class of a last fetch status.
   *
   * @param int|null $status
   *   The HTTP status code, 0 for no response, or NULL for a URL never fetched.
   */
  public static function of(?int $status): self {
    return match (TRUE) {
      $status === NULL => self::NotFetched,
      $status < 100 => self::NoResponse,
      $status < 200 => self::Informational,
      $status < 300 => self::Success,
      $status < 400 => self::Redirect,
      $status < 500 => self::ClientError,
      default => self::ServerError,
    };
  }

  /**
   * Gets a fetch status as text: the HTTP status code, "No response" or "Not fetched".
   *
   * @param int|null $status
   *   The HTTP status code, 0 for no response, or NULL for a URL never fetched.
   */
  public static function text(?int $status): string|\Stringable {
    return match ($status) {
      NULL => new TranslatableMarkup('Not fetched'),
      0 => new TranslatableMarkup('No response'),
      default => (string) $status,
    };
  }

  /**
   * Gets the label of the class, as the status filter offers the class.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::NotFetched => new TranslatableMarkup('Not fetched'),
      self::NoResponse => new TranslatableMarkup('No response'),
      self::Informational => new TranslatableMarkup('1xx Informational'),
      self::Success => new TranslatableMarkup('2xx Success'),
      self::Redirect => new TranslatableMarkup('3xx Redirect'),
      self::ClientError => new TranslatableMarkup('4xx Client error'),
      self::ServerError => new TranslatableMarkup('5xx Server error'),
    };
  }

  /**
   * Gets the colour of the class on a report page, as a CSS class modifier: success, info, warning, error or neutral.
   */
  public function tone(): string {
    return match ($this) {
      self::Success => 'success',
      self::Informational, self::Redirect => 'info',
      self::ClientError => 'warning',
      self::ServerError, self::NoResponse => 'error',
      self::NotFetched => 'neutral',
    };
  }

  /**
   * Gets how bad the class is, to pick the worst status of several URLs: higher is worse.
   *
   * A server error or no response is worst, then a client error, a redirect or an informational status, a URL not
   * fetched yet, and a success.
   *
   * @return int<0, 4>
   *   The severity, from 0 for a success to 4 for a server error or no response.
   */
  public function severity(): int {
    return match ($this->tone()) {
      'error' => 4,
      'warning' => 3,
      'info' => 2,
      'neutral' => 1,
      default => 0,
    };
  }

  /**
   * Gets the fill colour of the class in an export, as six hex digits: a light tint of the colour of the class (tone()).
   *
   * The colours are the fills of the Good, Neutral and Bad cell styles of spreadsheets, and a blue and a grey.
   */
  public function fill(): string {
    return match ($this->tone()) {
      'success' => 'C6EFCE',
      'info' => 'DDEBF7',
      'warning' => 'FFEB9C',
      'error' => 'FFC7CE',
      default => 'EDEDED',
    };
  }

  /**
   * Gets the range of status codes of a class of HTTP status codes, such as 400 to 499 for 4xx.
   *
   * @return array{int<100, 500>, int<199, 599>}|null
   *   The lowest and highest code, or NULL for not fetched and no response.
   */
  public function range(): ?array {
    return match ($this) {
      self::Informational => [100, 199],
      self::Success => [200, 299],
      self::Redirect => [300, 399],
      self::ClientError => [400, 499],
      self::ServerError => [500, 599],
      self::NotFetched, self::NoResponse => NULL,
    };
  }

}

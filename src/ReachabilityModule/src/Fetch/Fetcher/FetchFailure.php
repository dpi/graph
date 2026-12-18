<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TooManyRedirectsException;

/**
 * @internal
 */
final class FetchFailure {

  private const string UNRESOLVED = 'The host name does not resolve.';

  private const string UNCONNECTED = 'The host refused the connection, or cannot be reached.';

  private const string SECURE = 'The secure connection failed, such as a certificate that is not valid.';

  private const string CLOSED = 'The connection closed before the response was complete.';

  private const string INVALID_URL = 'The URL is not valid.';

  /**
   * The exceptions of Guzzle 8 that Guzzle 7 does not have.
   *
   * They are named as strings, so the class loads, and is analysed, with Guzzle 7. Guzzle 7 throws a ConnectException
   * or a RequestException in their place, and the cURL error tells why.
   */
  private const string CONNECT_TIMEOUT = 'GuzzleHttp\\Exception\\ConnectTimeoutException';

  private const string NETWORK_TIMEOUT = 'GuzzleHttp\\Exception\\NetworkTimeoutException';

  private const string RESPONSE_TIMEOUT = 'GuzzleHttp\\Exception\\ResponseTimeoutException';

  private const string NETWORK = 'GuzzleHttp\\Exception\\NetworkException';

  private const string RESPONSE_TRANSFER = 'GuzzleHttp\\Exception\\ResponseTransferException';

  /**
   * Why there was no response, by the number of the cURL error.
   *
   * @phpstan-var array<int, string>
   */
  private const array CURL_ERRORS = [
    // CURLE_UNSUPPORTED_PROTOCOL, CURLE_URL_MALFORMAT.
    1 => self::INVALID_URL,
    3 => self::INVALID_URL,
    // CURLE_COULDNT_RESOLVE_HOST.
    6 => self::UNRESOLVED,
    // CURLE_COULDNT_CONNECT.
    7 => self::UNCONNECTED,
    // CURLE_OPERATION_TIMEDOUT.
    28 => 'The connection or the response timed out.',
    // CURLE_SSL_CONNECT_ERROR, CURLE_PEER_FAILED_VERIFICATION (51 before libcurl 7.62.0), CURLE_SSL_ENGINE_NOTFOUND,
    // CURLE_SSL_ENGINE_SETFAILED, CURLE_SSL_CERTPROBLEM, CURLE_SSL_CIPHER, CURLE_PEER_FAILED_VERIFICATION,
    // CURLE_SSL_ENGINE_INITFAILED, CURLE_SSL_CACERT_BADFILE, CURLE_SSL_SHUTDOWN_FAILED, CURLE_SSL_CRL_BADFILE,
    // CURLE_SSL_ISSUER_ERROR, CURLE_SSL_PINNEDPUBKEYNOTMATCH, CURLE_SSL_INVALIDCERTSTATUS, CURLE_SSL_CLIENTCERT.
    35 => self::SECURE,
    51 => self::SECURE,
    53 => self::SECURE,
    54 => self::SECURE,
    58 => self::SECURE,
    59 => self::SECURE,
    60 => self::SECURE,
    66 => self::SECURE,
    77 => self::SECURE,
    80 => self::SECURE,
    82 => self::SECURE,
    83 => self::SECURE,
    90 => self::SECURE,
    91 => self::SECURE,
    98 => self::SECURE,
    // CURLE_HTTP2, CURLE_PARTIAL_FILE, CURLE_GOT_NOTHING, CURLE_SEND_ERROR, CURLE_RECV_ERROR, CURLE_HTTP2_STREAM,
    // CURLE_HTTP3.
    16 => self::CLOSED,
    18 => self::CLOSED,
    52 => self::CLOSED,
    55 => self::CLOSED,
    56 => self::CLOSED,
    92 => self::CLOSED,
    95 => self::CLOSED,
  ];

  private function __construct() {
  }

  /**
   * Gets why a request that threw got no response.
   *
   * @param \Throwable $e
   *   The exception of the HTTP client.
   * @param int|null $curlError
   *   The number of the cURL error of the transfer, or NULL without one.
   */
  public static function describe(\Throwable $e, ?int $curlError = NULL): string {
    return match (TRUE) {
      $e instanceof TooManyRedirectsException => \sprintf('Too many redirects: more than %d.', FetchRequest::MAX_REDIRECTS),
      self::is($e, self::CONNECT_TIMEOUT) => 'The connection to the host timed out.',
      self::is($e, self::NETWORK_TIMEOUT), self::is($e, self::RESPONSE_TIMEOUT) => 'The response timed out.',
      $curlError !== NULL && isset(self::CURL_ERRORS[$curlError]) => self::CURL_ERRORS[$curlError],
      $e instanceof ConnectException => 'The connection to the host failed.',
      self::is($e, self::NETWORK), self::is($e, self::RESPONSE_TRANSFER) => self::CLOSED,
      $e instanceof \InvalidArgumentException => self::INVALID_URL,
      default => 'The request failed.',
    };
  }

  /**
   * Checks whether an exception is of a class, which may not exist.
   */
  private static function is(\Throwable $e, string $class): bool {
    return $e instanceof $class;
  }

}

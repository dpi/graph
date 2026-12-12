<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3ClientInterface;
use Uri\WhatWg\Url;

/**
 * Configures the S3 File System module (s3fs) with the bucket of the test S3 server.
 *
 * The server is S3_TEST_URL (http://key:secret@host:port/bucket, set in phpunit.xml.dist), RustFS in DDEV and in CI.
 * Each test has a random s3fs root folder in the bucket, emptied after the test.
 */
trait S3fsTrait {

  /**
   * The bucket of the test server.
   */
  protected string $s3Bucket;

  /**
   * The s3fs root folder of the test, a random folder in the bucket.
   */
  protected string $s3RootFolder;

  /**
   * Skips the test when the test has no S3 server.
   */
  protected static function skipWithoutS3(): void {
    if ((string) \getenv('S3_TEST_URL') === '') {
      self::markTestSkipped('S3_TEST_URL is not set');
    }
  }

  /**
   * Installs the s3fs schema and config, sets s3fs to the test bucket in a random root folder, and makes the bucket.
   */
  protected function setUpS3fs(): void {
    $this->installSchema('s3fs', ['s3fs_file']);
    $this->installConfig(['s3fs']);
    $parsed = Url::parse((string) \getenv('S3_TEST_URL'));
    self::assertNotNull($parsed);
    $this->s3Bucket = \trim($parsed->getPath(), '/');
    $this->s3RootFolder = 'kernel-s3fs-' . $this->randomMachineName();
    $this->setSetting('s3fs.access_key', \rawurldecode($parsed->getUsername() ?? ''));
    $this->setSetting('s3fs.secret_key', \rawurldecode($parsed->getPassword() ?? ''));
    $this->config('s3fs.settings')
      ->set('bucket', $this->s3Bucket)
      ->set('region', 'us-east-1')
      ->set('use_customhost', TRUE)
      ->set('hostname', \sprintf('%s://%s:%d', $parsed->getScheme(), $parsed->getAsciiHost() ?? '', $parsed->getPort() ?? 80))
      ->set('use_path_style_endpoint', TRUE)
      ->set('disable_shared_config_files', TRUE)
      ->set('root_folder', $this->s3RootFolder)
      ->save();
    // s3fs keeps the config and the client of the first stream wrapper for the request.
    \drupal_static_reset();
    try {
      $this->s3Client()->createBucket(['Bucket' => $this->s3Bucket]);
    }
    catch (S3Exception $e) {
      if (!\in_array($e->getAwsErrorCode(), ['BucketAlreadyOwnedByYou', 'BucketAlreadyExists'], TRUE)) {
        throw $e;
      }
    }
  }

  /**
   * Deletes the objects of the root folder of the test.
   */
  protected function tearDownS3fs(): void {
    if ((string) \getenv('S3_TEST_URL') !== '' && isset($this->s3RootFolder)) {
      $this->s3Client()->deleteMatchingObjects($this->s3Bucket, $this->s3RootFolder . '/');
    }
  }

  /**
   * Gets the S3 client of s3fs.
   */
  protected function s3Client(): S3ClientInterface {
    $client = $this->container->get('s3fs')->getAmazonS3Client($this->config('s3fs.settings')->getRawData());
    \assert($client instanceof S3ClientInterface);
    return $client;
  }

}

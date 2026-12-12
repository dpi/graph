<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\s3fs\S3fsServiceInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Finds the site files in the S3 bucket of the S3 File System module (s3fs).
 *
 * Each scheme that s3fs stores is an S3FileSystem of the objects under the key
 * prefix of the scheme (S3fsSchemes). The objects are listed from the bucket,
 * not from the s3fs metadata cache, so a file that the cache does not know is
 * still found. The S3 client is the s3fs client, so the s3fs settings apply.
 *
 * What Drupal generates is skipped, and so are code and front end assets
 * (DrupalFileFilterFactory).
 */
#[AsEntityGraphListener(
    description: 'Finds the files in the S3 bucket of the S3 File System module, including the public and private files when the module stores them.',
    modules: ['s3fs'],
    packages: ['aws/aws-sdk-php'],
)]
final class S3fsFilesListener
{
    /**
     * The feature id that a site uses to enable or disable the listener
     * (EntityGraphListenersPass).
     */
    public const ID = 's3fs-files';

    /**
     * @param S3fsServiceInterface|null $s3fs
     *   the s3fs service, which makes the S3 client, or null when s3fs is not
     *   enabled
     */
    public function __construct(
        private readonly StreamWrapperManagerInterface $streamWrappers,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly Bridge\File\DrupalFileFilterFactory $fileFilterFactory,
        #[Autowire(service: 's3fs')]
        private readonly ?S3fsServiceInterface $s3fs = null,
    ) {
    }

    #[AsEventListener]
    public function collect(Bridge\Source\Event\CollectFileSystemsEvent $event): void
    {
        if (null === $this->s3fs) {
            return;
        }
        $config = $this->configFactory->get('s3fs.settings')->get();
        $config = \is_array($config) ? $config : [];
        $bucket = $config['bucket'] ?? null;
        if (!\is_string($bucket) || '' === $bucket) {
            return;
        }
        $schemes = Bridge\File\S3fsSchemes::create($this->streamWrappers, $this->configFactory);
        if ([] === $schemes->prefixes) {
            return;
        }
        $client = $this->s3fs->getAmazonS3Client($config);
        foreach ($schemes->prefixes as $scheme => $prefix) {
            $event->add(new Source\FileSystem\S3FileSystem(
                scheme: $scheme,
                client: $client,
                bucket: $bucket,
                ids: $event->ids,
                prefix: $prefix,
                filter: $this->fileFilterFactory->create($scheme),
            ));
        }
    }
}

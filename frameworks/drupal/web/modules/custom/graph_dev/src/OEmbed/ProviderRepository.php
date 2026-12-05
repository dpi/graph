<?php

declare(strict_types=1);

namespace Drupal\graph_dev\OEmbed;

use Drupal\media\OEmbed\Provider;
use Drupal\media\OEmbed\ProviderRepositoryInterface;
use function Safe\file_get_contents;

/**
 * Lists the dev site oEmbed providers from a local file.
 *
 * The providers, YouTube and Vimeo, are read from oembed/providers.json instead of oembed.com. The build makes no
 * request for the providers.
 */
final class ProviderRepository implements ProviderRepositoryInterface {

  /**
   * @var array<string, \Drupal\media\OEmbed\Provider>|null
   *   the providers keyed by name, or NULL until providers.json is read
   */
  private ?array $providers = NULL;

  public function getAll(): array {
    if ($this->providers === NULL) {
      $this->providers = [];
      $json = file_get_contents(\dirname(__DIR__, 2) . '/oembed/providers.json');
      foreach (\json_decode($json, TRUE, flags: \JSON_THROW_ON_ERROR) as $provider) {
        $this->providers[$provider['provider_name']] = new Provider($provider['provider_name'], $provider['provider_url'], $provider['endpoints']);
      }
    }

    return $this->providers;
  }

  public function get($provider_name): Provider {
    return $this->getAll()[$provider_name] ?? throw new \InvalidArgumentException("The dev site has no oEmbed provider named '{$provider_name}'.");
  }

}

<?php

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection;

use Dpi\Graph\Source;
use Symfony\Contracts\Service\ServiceLocatorTrait;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Locates graph sources by AsGraphSource name.
 *
 * The GraphServiceRegistrar::SOURCES service is an instance of this class and
 * is autowirable by this class name. Only the requested source is built.
 *
 * @implements ServiceProviderInterface<Source\GraphSourceInterface>
 */
final class GraphSourceLocator implements ServiceProviderInterface
{
    use ServiceLocatorTrait {
        get as private locate;
    }

    public function get(string $id): Source\GraphSourceInterface
    {
        $source = $this->locate($id);
        if (!$source instanceof Source\GraphSourceInterface) {
            throw new \LogicException(sprintf('The "%s" graph source is not a %s', $id, Source\GraphSourceInterface::class));
        }

        return $source;
    }

    /**
     * @return list<string>
     *   the AsGraphSource name of each source
     */
    public function names(): array
    {
        return array_map('strval', array_keys($this->getProvidedServices()));
    }
}

<?php

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter;
use Dpi\Graph\Props;

/**
 * An adapter that sets the class of node and edge props with a PropsFactoryInterface.
 *
 * When no factory is set, the adapter uses PropsFactory,
 * which returns NodeProps and EdgeProps.
 */
interface PropsFactoryAwareInterface extends Adapter\GraphAdapterInterface
{
    public function setPropsFactory(Props\PropsFactoryInterface $propsFactory): void;
}

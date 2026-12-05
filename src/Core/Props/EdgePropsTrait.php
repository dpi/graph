<?php

declare(strict_types=1);

namespace Dpi\Graph\Props;

/**
 * Implements EdgePropsInterface: PropsTrait, plus the reserved keys in
 * EdgeProps::RESERVED, the edge origins, and weights.
 */
trait EdgePropsTrait
{
    use OriginsTrait;
    use PropsTrait;

    final public function weight(string $key): int|float|null
    {
        $value = $this->number($key);

        return null !== $value && $value >= 0 && !is_nan($value) ? $value : null;
    }

    /**
     * @return list<string>
     */
    final protected static function reserved(): array
    {
        return EdgeProps::RESERVED;
    }
}

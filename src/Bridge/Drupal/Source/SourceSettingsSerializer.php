<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;

/**
 * Converts the settings of a source to and from the array that config stores.
 *
 * Each property of the settings object is a key of the array, in hyphen case
 * (HyphenCaseNameConverter). For example, MenuSettings with the `main` menu
 * is `['menus' => ['main']]`. The settings
 * object is made with the constructor of the settings class. A key that is
 * missing from the array gets the default of the constructor argument, so an
 * empty array makes the default settings.
 */
final readonly class SourceSettingsSerializer
{
    private function __construct(
        private NormalizerInterface&DenormalizerInterface $serializer,
    ) {
    }

    /**
     * Makes the serializer with the normalizers for objects, enums and
     * revision states.
     */
    public static function create(): self
    {
        return new self(serializer: new Serializer([new BackedEnumNormalizer(), new Bridge\Revision\RevisionStatesNormalizer(), new PropertyNormalizer(nameConverter: new HyphenCaseNameConverter())]));
    }

    /**
     * Makes the serializer from a Symfony serializer.
     *
     * Use this factory to add a normalizer for a settings class that has a
     * property the Symfony normalizers cannot convert.
     */
    public static function of(NormalizerInterface&DenormalizerInterface $serializer): self
    {
        return new self(serializer: $serializer);
    }

    /**
     * Gets the settings as an array of scalars and arrays, to store in config.
     *
     * @return array<string, mixed>
     */
    public function normalize(SourceSettingsInterface $settings): array
    {
        $data = $this->serializer->normalize($settings);
        if (!\is_array($data)) {
            throw new \UnexpectedValueException(\sprintf('The settings %s are not normalized to an array.', $settings::class));
        }

        /* @var array<string, mixed> $data */
        return $data;
    }

    /**
     * Makes the settings of a source from the array of normalize().
     *
     * The settings are an object of the settings class of the source. For
     * example, the settings of MenuGraphSource are MenuSettings.
     *
     * @template TSettings of SourceSettingsInterface
     *
     * @param class-string<ConfigurableSourceInterface<TSettings>> $source
     * @param array<mixed> $data
     *
     * @return TSettings
     */
    public function denormalize(string $source, array $data): SourceSettingsInterface
    {
        $class = $source::settingsClass();
        $settings = $this->serializer->denormalize($data, $class);
        if (!$settings instanceof $class) {
            throw new \UnexpectedValueException(\sprintf('The settings of %s are not denormalized to %s.', $source, $class));
        }

        return $settings;
    }
}

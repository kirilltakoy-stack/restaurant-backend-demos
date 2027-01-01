<?php

declare(strict_types=1);

use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

return [
    DenormalizerInterface::class => static fn (): Serializer => new Serializer([
        new BackedEnumNormalizer(),
        new ObjectNormalizer(propertyTypeExtractor: new ReflectionExtractor()),
    ]),
];

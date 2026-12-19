<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

/** Builds the strict JSON shapes Claude answers in: every property required, nothing extra. */
final class Schema
{
    public static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties),
            'additionalProperties' => false];
    }

    public static function list(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    public static function text(): array
    {
        return ['type' => 'string'];
    }

    public static function number(): array
    {
        return ['type' => 'number'];
    }

    public static function whole(): array
    {
        return ['type' => 'integer'];
    }

    public static function oneOf(array $values): array
    {
        return ['type' => 'string', 'enum' => $values];
    }
}

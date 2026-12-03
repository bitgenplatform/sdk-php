<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests;

/**
 * The public properties of a model, in depth and in order — what an integrator reads. A mapping that drops a field,
 * reads the wrong key of the body or invents one fails against a shape written by hand.
 */
trait ModelShape
{
    /** @return array<string, mixed> */
    private static function shapeOf(object $model): array
    {
        /** @var array<string, mixed> $shape */
        $shape = json_decode(json_encode($model, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        return $shape;
    }
}

<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use Illuminate\Support\Facades\Facade;

/** @mixin Manager */
final class Decoy extends Facade
{
    public static function __callStatic($method, #[\SensitiveParameter] $args): mixed
    {
        $manager = self::getFacadeRoot() ?? throw new \RuntimeException('A facade root has not been set.');

        return $manager->$method(...$args);
    }

    protected static function getFacadeAccessor(): string
    {
        return Manager::class;
    }
}

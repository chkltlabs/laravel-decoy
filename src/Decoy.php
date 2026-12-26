<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use Illuminate\Support\Facades\Facade;

/** @mixin Manager */
final class Decoy extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Manager::class;
    }
}

<?php

namespace Modules\Orientation\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class OrientationServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Orientation';

    protected string $nameLower = 'orientation';

    protected array $providers = [
        RouteServiceProvider::class,
    ];
}

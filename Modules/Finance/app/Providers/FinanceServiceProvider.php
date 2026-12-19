<?php

namespace Modules\Finance\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Finance\Console\Commands\RappelerEcheances;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FinanceServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Finance';

    protected string $nameLower = 'finance';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $this->commands([RappelerEcheances::class]);
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)
                ->command('finance:remind-echeances')
                ->dailyAt('07:00')
                ->withoutOverlapping();
        });
    }
}

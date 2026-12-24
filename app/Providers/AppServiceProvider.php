<?php

namespace App\Providers;

use App\Models\CaseModel;
use App\Observers\CaseObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(16)
            ->mixedCase()
            ->numbers()
            ->symbols());

        CaseModel::observe(CaseObserver::class);
    }
}

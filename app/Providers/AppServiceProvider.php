<?php
namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config([
            'database.connections.sqlite.busy_timeout'=>5000,
            'database.connections.sqlite.transaction_mode'=>'IMMEDIATE',
            'broadcasting.connections.reverb.client_options'=>['timeout'=>2, 'connect_timeout'=>1],
            'reverb.apps.apps.0.allowed_origins'=>config('naval.origins'),
            'reverb.apps.apps.0.accept_client_events_from'=>'none',
        ]);
    }
}

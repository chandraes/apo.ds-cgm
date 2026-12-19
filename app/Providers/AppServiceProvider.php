<?php

namespace App\Providers;

use App\Services\CompanyIdentity;
use App\Services\NotificationMonitor;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            Queue::looping([$this->app->make(NotificationMonitor::class), 'pulse']);
            Event::listen(MigrationStarted::class, function (MigrationStarted $event) {
                if ($event->method !== 'down') {
                    return;
                }
                $name = basename((new \ReflectionClass($event->migration))->getFileName(), '.php');
                if (DB::table('migrations')->where('migration', $name)->where('batch', 0)->exists()) {
                    throw new \RuntimeException("Rollback padanan historis ditolak untuk $name.");
                }
            });
        }

        foreach (CompanyIdentity::DOCUMENTS as $document) {
            $document::created([CompanyIdentity::class, 'issued']);
        }

        $identity = Schema::hasTable('settings') ? CompanyIdentity::current() : [];
        View::share([
            'global_app_name' => $identity['app_name'] ?? config('app.name'),
            'global_app_perusahaan' => $identity['app_perusahaan'] ?? null,
            'global_app_logo' => asset(! empty($identity['app_logo']) ? 'storage/'.$identity['app_logo'] : 'images/cgm.png'),
            'global_app_favicon' => asset(! empty($identity['app_favicon']) ? 'storage/'.$identity['app_favicon'] : 'images/sawit.svg'),
        ]);
    }
}

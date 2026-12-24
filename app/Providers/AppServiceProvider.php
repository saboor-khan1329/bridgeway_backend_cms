<?php

namespace App\Providers;

use App\Database\PostgresConnection;
use App\Support\FrontendCache;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Connection::resolverFor('pgsql', function ($connection, $database, $prefix, $config) {
            return new PostgresConnection($connection, $database, $prefix, $config);
        });
    }

    public function boot(): void
    {
        Paginator::useBootstrap();
        Event::listen(TransactionCommitted::class, static function (TransactionCommitted $event): void {
            FrontendCache::transactionCommitted($event->connection);
        });
    }
}

<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes;

use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Likes\Support\Transactions;

final class LikesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/likes.php', 'pharaonic.likes');

        $this->app->singleton(Transactions::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'likes');

        // Laravel's own after-commit dispatch starts at 8.19 (ShouldDispatchAfterCommit
        // at 10.30), so the package follows the transactions itself.
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            $this->transactions()->began($event);
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            $this->transactions()->committed($event);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            $this->transactions()->rolledBack($event);
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/likes.php' => $this->app->configPath('pharaonic/likes.php'),
            ], ['pharaonic', 'laravel-likes', 'pharaonic-config', 'likes-config']);

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], ['pharaonic', 'laravel-likes', 'pharaonic-migrations', 'likes-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->resourcePath('lang/vendor/likes'),
            ], ['pharaonic', 'laravel-likes', 'pharaonic-translations', 'likes-translations']);
        }
    }

    private function transactions(): Transactions
    {
        $transactions = $this->app->make(Transactions::class);
        assert($transactions instanceof Transactions);

        return $transactions;
    }
}

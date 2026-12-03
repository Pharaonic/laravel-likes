<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Likes\Support\Transactions;

/**
 * End the open transaction the way a failed commit does: the level drops, no event fires.
 */
function likesFailCommit(Connection $connection): void
{
    $connection->getPdo()->rollBack();
    Closure::bind(fn () => $this->transactions = max(0, $this->transactions - 1), $connection, Connection::class)();
}

test('callbacks of a transaction ended without an event never reach a later commit', function () {
    $connection = DB::connection();
    $transactions = $this->app->make(Transactions::class);
    $ran = [];

    $connection->beginTransaction();
    $transactions->afterCommit($connection, function () use (&$ran) {
        $ran[] = 'stale commit';
    });
    $transactions->afterRollback($connection, function () use (&$ran) {
        $ran[] = 'stale rollback';
    });
    likesFailCommit($connection);
    expect($connection->transactionLevel())->toBe(0);

    $connection->transaction(function () use ($connection, $transactions, &$ran) {
        $transactions->afterCommit($connection, function () use (&$ran) {
            $ran[] = 'fresh commit';
        });
    });

    expect($ran)->toBe(['stale rollback', 'fresh commit']);
});

test('callbacks of a nested level ended without an event are discarded', function () {
    $connection = DB::connection();
    $transactions = $this->app->make(Transactions::class);
    $ran = [];

    $connection->transaction(function () use ($connection, $transactions, &$ran) {
        $connection->beginTransaction();
        $transactions->afterCommit($connection, function () use (&$ran) {
            $ran[] = 'stale';
        });
        Closure::bind(fn () => $this->transactions--, $connection, Connection::class)();

        $transactions->afterCommit($connection, function () use (&$ran) {
            $ran[] = 'outer';
        });
    });

    expect($ran)->toBe(['outer']);
});

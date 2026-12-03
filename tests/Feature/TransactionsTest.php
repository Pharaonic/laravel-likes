<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Tests\Feature;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Likes\Support\Transactions;
use Pharaonic\Laravel\Likes\Tests\TestCase;

/**
 * The after-commit bookkeeping behind the like events.
 */
class TransactionsTest extends TestCase
{
    /**
     * End the open transaction the way a failed commit does: the level drops, no event fires.
     */
    private function failCommit(Connection $connection): void
    {
        $connection->getPdo()->rollBack();
        Closure::bind(fn () => $this->transactions = max(0, $this->transactions - 1), $connection, Connection::class)();
    }

    public function test_callbacks_of_a_transaction_ended_without_an_event_never_reach_a_later_commit(): void
    {
        $connection = DB::connection();
        $ran = [];

        $connection->beginTransaction();
        $this->transactions()->afterCommit($connection, function () use (&$ran) {
            $ran[] = 'stale commit';
        });
        $this->transactions()->afterRollback($connection, function () use (&$ran) {
            $ran[] = 'stale rollback';
        });
        $this->failCommit($connection);
        $this->assertSame(0, $connection->transactionLevel());

        $connection->transaction(function () use ($connection, &$ran) {
            $this->transactions()->afterCommit($connection, function () use (&$ran) {
                $ran[] = 'fresh commit';
            });
        });

        $this->assertSame(['stale rollback', 'fresh commit'], $ran);
    }

    public function test_callbacks_of_a_nested_level_ended_without_an_event_are_discarded(): void
    {
        $connection = DB::connection();
        $ran = [];

        $connection->transaction(function () use ($connection, &$ran) {
            $connection->beginTransaction();
            $this->transactions()->afterCommit($connection, function () use (&$ran) {
                $ran[] = 'stale';
            });
            Closure::bind(fn () => $this->transactions--, $connection, Connection::class)();

            $this->transactions()->afterCommit($connection, function () use (&$ran) {
                $ran[] = 'outer';
            });
        });

        $this->assertSame(['outer'], $ran);
    }

    private function transactions(): Transactions
    {
        return $this->app->make(Transactions::class);
    }
}

<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Support;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Callbacks run once the outermost transaction commits, or once the level they
 * were registered at rolls back. Laravel's own after-commit support starts at 8.19.
 *
 * Laravel lowers the transaction level without an event when a commit fails, so
 * an entry above the level a transaction ends at is treated as rolled back
 * before anything else runs: it never reaches a later, unrelated commit.
 *
 * A transaction opened without an event, as the one RefreshDatabase opens
 * around a test and never commits, does not count: the outermost transaction
 * is the first one opened above it, as with Laravel's own after-commit handling.
 *
 * @internal
 */
final class Transactions
{
    /**
     * @var array<string, array<int, array{level: int, commit: Closure|null, rollback: Closure|null}>>
     */
    private array $pending = [];

    /**
     * The levels opened without an event, per connection.
     *
     * @var array<string, int>
     */
    private array $base = [];

    /**
     * The level each connection was at when the package last saw it.
     *
     * @var array<string, int>
     */
    private array $seen = [];

    /**
     * Run the callback after the transaction commits, or now when none is open.
     */
    public function afterCommit(ConnectionInterface $connection, Closure $callback): void
    {
        $name = self::name($connection);
        $level = $connection->transactionLevel();

        if ($level <= $this->observe($name, $level)) {
            $this->discardAbove($name, $level);
            $callback();

            return;
        }

        $this->push($connection, $callback, null);
    }

    /**
     * Run the callback if the current transaction level rolls back.
     */
    public function afterRollback(ConnectionInterface $connection, Closure $callback): void
    {
        $level = $connection->transactionLevel();

        if ($level > $this->observe(self::name($connection), $level)) {
            $this->push($connection, null, $callback);
        }
    }

    /**
     * A transaction beginning at a level means the earlier ones at that level or above have ended.
     */
    public function began(TransactionBeginning $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();

        $this->observe($name, $level - 1);
        $this->seen[$name] = $level;
        $this->discardAbove($name, $level - 1);
    }

    public function committed(TransactionCommitted $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();
        $base = $this->observe($name, $level);

        // The transaction that committed was at $level + 1; anything above it ended unnoticed.
        $this->discardAbove($name, $level + 1);

        if (! isset($this->pending[$name])) {
            return;
        }

        if ($level > $base) {
            foreach ($this->pending[$name] as $index => $entry) {
                $this->pending[$name][$index]['level'] = min($entry['level'], $level);
            }

            return;
        }

        $entries = $this->pending[$name];
        unset($this->pending[$name]);

        foreach ($entries as $entry) {
            if ($entry['commit'] !== null) {
                ($entry['commit'])();
            }
        }
    }

    public function rolledBack(TransactionRolledBack $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();
        $this->observe($name, $level);

        if (! isset($this->pending[$name])) {
            return;
        }

        $this->discardAbove($name, $level);
    }

    /**
     * Drop the entries registered above a level, running their rollback callbacks.
     */
    private function discardAbove(string $name, int $level): void
    {
        if (! isset($this->pending[$name])) {
            return;
        }

        $kept = [];
        $discarded = [];

        foreach ($this->pending[$name] as $entry) {
            if ($entry['level'] > $level) {
                $discarded[] = $entry;
            } else {
                $kept[] = $entry;
            }
        }

        if ($kept === []) {
            unset($this->pending[$name]);
        } else {
            $this->pending[$name] = $kept;
        }

        foreach ($discarded as $entry) {
            if ($entry['rollback'] !== null) {
                ($entry['rollback'])();
            }
        }
    }

    private function push(ConnectionInterface $connection, ?Closure $commit, ?Closure $rollback): void
    {
        $name = self::name($connection);
        $this->discardAbove($name, $connection->transactionLevel());

        $this->pending[$name][] = [
            'level' => $connection->transactionLevel(),
            'commit' => $commit,
            'rollback' => $rollback,
        ];
    }

    /**
     * Record the level the connection is at, and return how many of its
     * levels were opened without an event. Levels above the last one seen were
     * opened without one; a level below it means the ones above it ended.
     */
    private function observe(string $name, int $level): int
    {
        if ($level > ($this->seen[$name] ?? 0)) {
            $this->base[$name] = $level;
        } elseif (isset($this->base[$name]) && $this->base[$name] > $level) {
            $this->base[$name] = $level;
        }

        $this->seen[$name] = $level;

        return $this->base[$name] ?? 0;
    }

    private static function name(ConnectionInterface $connection): string
    {
        return $connection instanceof \Illuminate\Database\Connection ? (string) $connection->getName() : '';
    }
}

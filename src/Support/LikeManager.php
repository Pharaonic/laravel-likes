<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Support;

use Illuminate\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use Pharaonic\Laravel\Likes\Events\LikeCreated;
use Pharaonic\Laravel\Likes\Events\LikeRemoved;
use Pharaonic\Laravel\Likes\Models\Like;
use Pharaonic\Laravel\Likes\Relations\LikesMorphMany;
use Stringable;

/**
 * The one place that reads and writes likes, shared by CanLike and HasLikes.
 *
 * @internal
 */
final class LikeManager
{
    /**
     * The longest morph type the likes table stores.
     */
    public const TYPE_LENGTH = 191;

    /**
     * The longest key the likes table stores.
     */
    public const KEY_LENGTH = 64;

    /**
     * How many times a write runs, in all, when concurrent requests keep
     * getting in its way: one budget shared by every reason to run it again.
     */
    private const ATTEMPTS = 5;

    /**
     * Like the likeable. True when this call created the like.
     */
    public static function like(Model $liker, Model $likeable): bool
    {
        return self::insert($liker, $likeable, false)[1];
    }

    /**
     * Remove the like. True when this call deleted it.
     */
    public static function unlike(Model $liker, Model $likeable): bool
    {
        $like = Like::query()->useWritePdo()->where(self::pair($liker, $likeable))->first();

        return $like instanceof Like && self::remove($like, $liker, $likeable);
    }

    /**
     * Like the likeable, or remove the like when it exists. Returns the new state.
     *
     * The insert comes first, so the unique index rather than a read decides
     * which branch runs; no lock is held between the two steps.
     */
    public static function toggle(Model $liker, Model $likeable): bool
    {
        [$like, $created] = self::insert($liker, $likeable, true);

        if ($created) {
            return true;
        }

        if ($like === null) {
            return self::has($liker, $likeable);
        }

        self::remove($like, $liker, $likeable);

        return false;
    }

    /**
     * Whether the liker likes the likeable. False when either one is unsaved.
     */
    public static function has(Model $liker, Model $likeable): bool
    {
        if (! self::isPersisted($liker) || ! self::isPersisted($likeable)) {
            return false;
        }

        return Like::query()->where(self::pair($liker, $likeable))->exists();
    }

    /**
     * The likes given (liker) or received (likeable) by the model.
     *
     * @template TDeclaringModel of Model
     *
     * @param  TDeclaringModel  $parent
     * @return MorphMany<Like, TDeclaringModel>
     */
    public static function relation(Model $parent, string $side): MorphMany
    {
        $like = new Like;
        $table = $like->getTable();

        return new LikesMorphMany(
            $like->newQuery(),
            $parent,
            $table.'.'.$side.'_type',
            $table.'.'.$side.'_id',
            $parent->getKeyName()
        );
    }

    /**
     * Limit a likes query to one liker or likeable. An unsaved model matches nothing.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function constrain(Builder $query, string $side, Model $model): void
    {
        if (! self::isPersisted($model)) {
            $query->whereRaw('0 = 1');

            return;
        }

        [$type, $key] = self::endpoint($model, $side);

        $query->where($query->qualifyColumn($side.'_type'), $type);
        $query->where($query->qualifyColumn($side.'_id'), $key);
    }

    /**
     * Delete the likes of a model that is being deleted, unless it is only soft deleted.
     */
    public static function cleanUp(Model $model, string $side): void
    {
        if (! (bool) Config::get('pharaonic.likes.cleanup_on_delete', true)) {
            return;
        }

        if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
            return;
        }

        $key = self::key($model);

        if ($key === null) {
            return;
        }

        Like::query()->toBase()
            ->where($side.'_type', $model->getMorphClass())
            ->where($side.'_id', $key)
            ->delete();
    }

    /**
     * Whether the database refused a row because of a unique index.
     *
     * Decided from the SQLSTATE and the driver's error code, never from the
     * exception message, which also holds the statement's bindings: a key or
     * type a user sent could otherwise make another error look like this one.
     */
    public static function isUniqueViolation(QueryException $exception): bool
    {
        [$sqlState, $driverCode, $driverMessage] = self::driverError($exception);

        return match ($sqlState) {
            // PostgreSQL: unique_violation.
            '23505' => true,
            // MySQL and MariaDB: ER_DUP_ENTRY, ER_DUP_ENTRY_WITH_KEY_NAME.
            // SQL Server: duplicate key in a unique index or constraint.
            // SQLite: SQLITE_CONSTRAINT (19, or SQLITE_CONSTRAINT_UNIQUE 2067 with
            // extended codes), which covers every constraint, so its own text decides.
            '23000' => in_array($driverCode, [1062, 1586, 2601, 2627], true)
                || (in_array($driverCode, [19, 2067], true) && str_starts_with($driverMessage, 'UNIQUE constraint failed: ')),
            default => false,
        };
    }

    /**
     * Whether the database rolled the statement back to break a deadlock.
     */
    public static function isDeadlock(QueryException $exception): bool
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $sqlState = isset($errorInfo[0]) && is_string($errorInfo[0]) ? $errorInfo[0] : (string) $exception->getCode();
        $driverCode = $errorInfo[1] ?? null;

        // MySQL and MariaDB report ER_LOCK_DEADLOCK (1213) as 40001, like SQL
        // Server's deadlock victim; PostgreSQL uses 40P01 for deadlock_detected.
        return in_array($sqlState, ['40001', '40P01'], true) || $driverCode === 1213;
    }

    /**
     * Whether MariaDB refused a read because the row changed after the
     * transaction's snapshot (ER_CHECKREAD, error 1020, innodb_snapshot_isolation,
     * on by default from MariaDB 11.6.2) and rolled the transaction back.
     * Only the driver's error code is read: the exception's message carries
     * the bindings, so a value a user sent could otherwise make another error
     * look like this one.
     */
    public static function isSnapshotConflict(QueryException $exception): bool
    {
        [, $driverCode] = self::driverError($exception);

        return $driverCode === 1020 || $driverCode === '1020';
    }

    /**
     * Whether the unique index that refused the row is the pair's own
     * ({table}_unique_pair), read from the driver's error text where the
     * database places the index name, never from the values it quotes.
     *
     * MySQL and MariaDB end the text with the key name; PostgreSQL names the
     * constraint on its first line, before the DETAIL line that quotes the
     * values; SQL Server names it before "The duplicate key value is". SQLite
     * lists columns instead, which never matters here, because it writes one
     * transaction at a time; nor does a server whose messages are translated:
     * both fall back to a locking read.
     */
    public static function isPairViolation(QueryException $exception, string $table): bool
    {
        if (! self::isUniqueViolation($exception)) {
            return false;
        }

        [$sqlState, $driverCode, $driverMessage] = self::driverError($exception);
        $index = preg_quote($table.'_unique_pair', '/');

        if (in_array($driverCode, [1062, 1586], true)) {
            return preg_match("/ for key '(?:[^'.]+\\.)?".$index."'\\z/", $driverMessage) === 1;
        }

        if ($sqlState === '23505') {
            return preg_match('/\\AERROR:\\s+duplicate key value violates unique constraint "'.$index.'"(?:\\R|\\z)/', $driverMessage) === 1;
        }

        if (in_array($driverCode, [2601, 2627], true)) {
            return preg_match("/\\A(?:\\[[^\\]]*\\])*(?:Violation of UNIQUE KEY constraint '".$index."'\\.|Cannot insert duplicate key row in object '[^']*' with unique index '".$index."'\\.)/", $driverMessage) === 1;
        }

        return false;
    }

    /**
     * The SQLSTATE, the driver's error code and the driver's own error text,
     * without the statement and bindings Laravel appends to the message.
     *
     * @return array{0: string, 1: int|string|null, 2: string}
     */
    private static function driverError(QueryException $exception): array
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $sqlState = isset($errorInfo[0]) && is_string($errorInfo[0]) ? $errorInfo[0] : (string) $exception->getCode();
        $driverCode = isset($errorInfo[1]) && (is_int($errorInfo[1]) || is_string($errorInfo[1])) ? $errorInfo[1] : null;

        if (isset($errorInfo[2]) && is_string($errorInfo[2])) {
            return [$sqlState, $driverCode, $errorInfo[2]];
        }

        // No errorInfo: the driver's message, without PDO's "SQLSTATE[...]: ...: code " prefix.
        $previous = $exception->getPrevious();
        $message = $previous instanceof \PDOException ? $previous->getMessage() : '';

        return [$sqlState, $driverCode, (string) preg_replace('/\\ASQLSTATE\\[\\w+\\]: [^:]*: (?:\\d+ )?/', '', $message)];
    }

    /**
     * Dispatch the event after the outermost transaction on the connection
     * commits, or now when none is open. A rollback drops it. Whether it is
     * dispatched at all is decided now, when the change is made.
     */
    private static function dispatch(ConnectionInterface $connection, object $event): void
    {
        if (! EventSwitch::enabled()) {
            return;
        }

        Container::getInstance()->make(Transactions::class)->afterCommit($connection, static function () use ($event): void {
            Event::dispatch($event);
        });
    }

    /**
     * A package message in the application's current locale.
     *
     * @param  array<string, string>  $replace
     */
    public static function message(string $key, array $replace = []): string
    {
        $message = Lang::get('likes::messages.'.$key, $replace);

        return is_string($message) ? $message : $key;
    }

    /**
     * Insert the like, unless the pair already has one.
     *
     * Without $needsRow, a refusal by the pair's own unique index is enough to
     * report "already liked" when the row can't be read: inside a transaction,
     * MySQL and MariaDB read from the transaction's snapshot, which misses a like
     * another request committed since, and MariaDB 11.6+ (innodb_snapshot_isolation)
     * rolls the whole transaction back with error 1020 when a locking read reaches
     * that row. With $needsRow (toggleLike() has to delete it), the row is read
     * with a locking read, and that error reaches the caller like a deadlock.
     *
     * @return array{0: Like|null, 1: bool} the like (null when a model event
     *                                      cancelled the insert, or when the pair's like exists but
     *                                      was not read), and whether this call created it
     */
    private static function insert(Model $liker, Model $likeable, bool $needsRow): array
    {
        $pair = self::pair($liker, $likeable);

        for ($attempt = 1; ; $attempt++) {
            $like = new Like($pair);
            $connection = $like->getConnection();
            $inTransaction = $connection->transactionLevel() > 0;

            try {
                $saved = self::save($like, $connection, $inTransaction);
            } catch (QueryException $exception) {
                if (self::isUniqueViolation($exception)) {
                    $existing = self::findPair($pair);

                    if ($existing instanceof Like) {
                        return [$existing, false];
                    }

                    if ($inTransaction) {
                        if (! $needsRow && self::isPairViolation($exception, $like->getTable())) {
                            return [null, false];
                        }

                        $existing = self::findPair($pair, true);

                        if ($existing instanceof Like) {
                            return [$existing, false];
                        }
                    }

                    // The like was deleted between the insert and the read: insert
                    // again. When it keeps missing, another unique index refused the
                    // row, which is not ours to swallow.
                } elseif (! self::canRetry($exception, $connection)) {
                    throw $exception;
                }

                if ($attempt >= self::ATTEMPTS) {
                    throw $exception;
                }

                self::pause($attempt);

                continue;
            }

            if (! $saved) {
                return [null, false];
            }

            self::dispatch($connection, new LikeCreated($like, $liker, $likeable));

            return [$like, true];
        }
    }

    /**
     * Save the like. Inside a transaction, a savepoint keeps a refused insert
     * from aborting the caller's transaction (PostgreSQL aborts it otherwise).
     */
    private static function save(Like $like, ConnectionInterface $connection, bool $inTransaction): bool
    {
        if (! $inTransaction) {
            return $like->save();
        }

        return (bool) $connection->transaction(static function () use ($like): bool {
            return $like->save();
        });
    }

    /**
     * Delete the like. True when this call deleted the row.
     */
    private static function remove(Like $like, Model $liker, Model $likeable): bool
    {
        $deleted = false;

        for ($attempt = 1; ; $attempt++) {
            try {
                $deleted = Like::query()->toBase()->where($like->getKeyName(), $like->getKey())->delete() > 0;

                break;
            } catch (QueryException $exception) {
                if ($attempt >= self::ATTEMPTS || ! self::canRetry($exception, $like->getConnection())) {
                    throw $exception;
                }

                self::pause($attempt);
            }
        }

        if ($deleted) {
            $like->exists = false;

            self::dispatch($like->getConnection(), new LikeRemoved($like, $liker, $likeable));
        }

        return $deleted;
    }

    /**
     * The pair's like, read from the write connection so a lagging replica
     * can't hide a row the statement before just wrote or kept.
     *
     * With $locking, the read is a locking read (sharedLock()): inside a
     * transaction, a plain read on MySQL and MariaDB (REPEATABLE READ) returns
     * the snapshot the transaction started from, which misses a row another
     * request committed since; a locking read returns it. The refused insert
     * already holds that lock. Outside a transaction the plain read already
     * sees it, and a locking read could deadlock with concurrent writes of the pair.
     *
     * @param  array{liker_type: string, liker_id: string, likeable_type: string, likeable_id: string}  $pair
     */
    private static function findPair(array $pair, bool $locking = false): ?Like
    {
        $query = Like::query()->where($pair);
        $query->getQuery()->useWritePdo();

        if ($locking) {
            $query->sharedLock();
        }

        return $query->first();
    }

    /**
     * Whether a failed statement can simply run again: a deadlock, or
     * MariaDB's snapshot conflict (error 1020), outside a transaction. Inside
     * one, the database rolled the whole transaction back, so only the caller
     * can retry it.
     */
    private static function canRetry(QueryException $exception, ConnectionInterface $connection): bool
    {
        return (self::isDeadlock($exception) || self::isSnapshotConflict($exception))
            && $connection->transactionLevel() === 0;
    }

    /**
     * Wait a short, growing, jittered pause before a write runs again, so
     * racing writers stop colliding.
     */
    private static function pause(int $attempt): void
    {
        usleep(random_int(5000, 20000) * $attempt);
    }

    /**
     * The four columns that identify the like of a pair.
     *
     * @return array{liker_type: string, liker_id: string, likeable_type: string, likeable_id: string}
     */
    private static function pair(Model $liker, Model $likeable): array
    {
        [$likerType, $likerId] = self::endpoint($liker, 'liker');
        [$likeableType, $likeableId] = self::endpoint($likeable, 'likeable');

        return [
            'liker_type' => $likerType,
            'liker_id' => $likerId,
            'likeable_type' => $likeableType,
            'likeable_id' => $likeableId,
        ];
    }

    /**
     * The morph type and key the likes table stores for the model.
     *
     * @return array{0: string, 1: string}
     *
     * @throws InvalidArgumentException when the model is unsaved, or its type or key does not fit
     */
    private static function endpoint(Model $model, string $side): array
    {
        if (! $model->exists) {
            throw new InvalidArgumentException(self::message('unsaved', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
            ]));
        }

        $key = self::key($model);

        if ($key === null) {
            throw new InvalidArgumentException(self::message('no_key', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
            ]));
        }

        if (mb_strlen($key) > self::KEY_LENGTH) {
            throw new InvalidArgumentException(self::message('key_too_long', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
                'length' => (string) mb_strlen($key), 'max' => (string) self::KEY_LENGTH,
            ]));
        }

        $type = $model->getMorphClass();

        if (mb_strlen($type) > self::TYPE_LENGTH) {
            throw new InvalidArgumentException(self::message('type_too_long', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
                'length' => (string) mb_strlen($type), 'max' => (string) self::TYPE_LENGTH,
            ]));
        }

        return [$type, $key];
    }

    /**
     * Whether the model is saved and has a usable key.
     */
    private static function isPersisted(Model $model): bool
    {
        return $model->exists && self::key($model) !== null;
    }

    /**
     * The model key as the string the likes table stores, or null when it has none.
     */
    private static function key(Model $model): ?string
    {
        return self::keyToString($model->getKey());
    }

    /**
     * A key as the string the likes table stores, or null when it is not a usable key.
     */
    public static function keyToString(mixed $key): ?string
    {
        if (! is_int($key) && ! is_string($key) && ! $key instanceof Stringable) {
            return null;
        }

        $key = (string) $key;

        return $key === '' ? null : $key;
    }
}

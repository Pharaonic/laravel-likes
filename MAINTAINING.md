# Maintaining This Package

This file records package-specific maintainer facts that are safe to keep in the public repository.

## Purpose

Polymorphic likes between any two Eloquent models: `CanLike` for the model that likes, `HasLikes` for the model that is liked, one `likes` table whose unique index keeps each pair to one row.

## Supported Laravel lines

One branch per Laravel major, from `6.x` to the newest major. Each line's PHP range, `illuminate/*` constraint, and tools follow the Pharaonic Laravel line table. `6.x` runs PHPUnit; later lines run Pest.

## Core library

None. Everything the package does is Eloquent glue.

## Public API invariants

Configuration keys (`pharaonic.likes.*`), publish tags, and registered Blade, Artisan, macro, and validation names are public API.

- Configuration: `pharaonic.likes.table` (default `likes`), `pharaonic.likes.events` (default `true`) and `pharaonic.likes.cleanup_on_delete` (default `true`).
- Publish tags: `pharaonic`, `laravel-likes`, `pharaonic-config`, `likes-config`, `pharaonic-migrations`, `likes-migrations`, `pharaonic-translations`, and `likes-translations`.
- Translations: `resources/lang/{en,ar}/messages.php`, namespace `likes`; the keys are public API.
- `CanLike`: `like()`, `unlike()`, `hasLiked()`, `toggleLike()`, `givenLikes()`. `HasLikes`: `likes()`, `likeBy()`, `unlikeBy()`, `likedBy()`, `scopeWhereLikedBy()`. Neither trait defines a method of the other, so a model can use both.
- `like()`, `likeBy()`, `unlike()`, and `unlikeBy()` return whether the call changed the table; `toggleLike()` returns the state it left. `hasLiked()` and `likedBy()` return false for an unsaved model; the writes throw `InvalidArgumentException` for one.
- `Models\Like` with `liker()`, `likeable()`, `scopeWhereLiker()`, `scopeWhereLikeable()`, the static `withoutLikeEvents()`, and the columns `liker_type`, `liker_id`, `likeable_type`, `likeable_id`.
- `Events\LikeCreated` and `Events\LikeRemoved`, each with public `$like`, `$liker`, and `$likeable`, dispatched only when the call inserted or deleted the row.
- `Support\*` (`LikeManager`, `EventSwitch`, `Transactions`) and `Relations\LikesMorphMany` are internal.

## Package-specific constraints

- The migration file name `2026_11_04_000001_create_pharaonic_likes_table.php` and its class `CreatePharaonicLikesTable` never change. The class is named because `6.x` supports Laravel below 8.37, and it is not `CreateLikesTable` so it never collides with the class `pharaonic/laravel-users` ships.
- Later schema changes go in new migrations, never in the released one.
- The migration refuses to run over an existing table (it may be the `laravel-users` table without the unique index).
- Uniqueness comes from the `{table}_unique_pair` index, never from a read before the write. A unique violation counts as "already liked" only when the pair's row can be read afterwards, or, inside a transaction, when the database names `{table}_unique_pair` as the refusing index; otherwise the insert is retried, then the exception is rethrown. Inside a transaction a plain read under MySQL's and MariaDB's REPEATABLE READ returns the transaction's snapshot and misses a row another request committed since; `toggleLike()` then takes a locking read (`sharedLock()`) to find the row it deletes.
- A deadlock (SQLSTATE `40001` or `40P01`, MySQL error 1213) or MariaDB's snapshot conflict (driver code 1020, read from `errorInfo` only) on the insert or delete runs the statement again, but only outside a transaction: inside one, the database already rolled the caller's transaction back. Every run after the first waits a jittered pause (5 to 20 ms times the run number), and every reason to run again shares one budget of 5 runs (`LikeManager::ATTEMPTS`), as in `laravel-reacts`. The package never passes `attempts` to `transaction()`: its savepoint runs once, and inside a caller's transaction a concurrency error reaches the caller (as `DeadlockException` from Laravel 12.29 on).
- Ids are stored as strings (`varchar(64)`), so the likes relations compare the parent key as a string in `has()`, `whereHas()`, and `withCount()` (`LikesMorphMany`): PostgreSQL refuses `bigint = varchar` and `uuid = varchar`. MySQL uses `CONCAT()` rather than `CAST()`, which fails when the connection collation differs from the table's.
- Events wait for the outermost commit on the likes connection and are dropped on rollback. `Support\Transactions` follows `TransactionBeginning`, `TransactionCommitted` and `TransactionRolledBack` itself, because Laravel's after-commit dispatch starts at 8.19 and every line shares the code. Whether a change dispatches is decided when it is made (`Support\EventSwitch`), so a change made inside `withoutLikeEvents()` stays silent when its transaction commits later. Levels opened without a transaction event, such as the transaction `RefreshDatabase` opens around a test, do not count: the outermost transaction is the first one opened above them (`tests/RefreshDatabase`). The `withoutLikeEvents()` name avoids Eloquent's own `Model::withoutEvents()`.
- After a refused insert inside a transaction, `like()` reports "already liked" from the refusal of `{table}_unique_pair` itself when a plain read misses the row (the transaction's snapshot); it never takes a locking read there. MariaDB 11.6+ (`innodb_snapshot_isolation`) answers a locking read that reaches a row committed after the snapshot with error 1020 and rolls the transaction back; which index the read uses decides whether it happens. `toggleLike()` needs the row and leaves that error to the caller, like a deadlock.
- `phpstan.neon.dist` also analyses `tests/Fixtures`: PHPStan analyses a trait only through a class that uses it.
- `ConcurrencyTest` runs separate PHP processes (`tests/Processes/worker.php`) against a shared database: a SQLite file by default, MySQL, MariaDB or PostgreSQL through the `LIKES_DB*` environment variables (the `databases` job of `.github/workflows/build.yml`).
- The published-migration test needs a process where the migration class was never declared. `6.x` runs it as a PHPUnit class in separate processes; Pest cannot, so later lines run `tests/Processes/published-migration.php` as a subprocess.
- From `10.x` on, the package ships Laravel Boost resources: `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/likes-development/SKILL.md`, checked by `tests/Unit/BoostResourcesTest.php`, which also renders the guideline through Blade. Boost compiles the guideline with Blade, so every code snippet sits inside `@verbatim`. They describe only public API, stay the same on every line from `10.x` except the guideline's note on which Boost installs the skill, and change with the API. The lines below `10.x` have none, because Boost needs Laravel 10.

## Branch notes

Fixes land on the oldest affected line and are ported to every later line and `develop`.

## Documentation

https://pharaonic.dev/packages/laravel/likes

Keep this file factual and package-specific. General Pharaonic engineering policy belongs in the private engineering repository, not here.

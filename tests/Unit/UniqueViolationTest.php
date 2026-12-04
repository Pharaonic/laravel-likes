<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Pharaonic\Laravel\Likes\Support\LikeManager;

/**
 * A query exception carrying PDO's errorInfo: SQLSTATE, driver code, and the driver's own text.
 *
 * @param  array<int, string>  $bindings
 */
function likesQueryException(string $sqlState, ?int $driverCode, string $message, array $bindings = []): QueryException
{
    $pdo = new PDOException('SQLSTATE['.$sqlState.']: '.$message);
    $pdo->errorInfo = [$sqlState, $driverCode, $message];

    return new QueryException('testing', 'insert into "likes" values (?)', $bindings, $pdo);
}

test('only unique violations are recognized', function (string $sqlState, ?int $driverCode, string $message, bool $unique) {
    expect(LikeManager::isUniqueViolation(likesQueryException($sqlState, $driverCode, $message)))->toBe($unique);
})->with([
    'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'likes_unique_pair'", true],
    'mysql not null' => ['23000', 1048, "Column 'liker_id' cannot be null", false],
    'mysql foreign key' => ['23000', 1452, 'Cannot add or update a child row', false],
    'mysql gone away' => ['HY000', 2006, 'MySQL server has gone away', false],
    'pgsql unique violation' => ['23505', 7, 'ERROR:  duplicate key value violates unique constraint "likes_unique_pair"', true],
    'pgsql not null' => ['23502', 7, 'ERROR:  null value in column "liker_id"', false],
    'sqlite unique' => ['23000', 19, 'UNIQUE constraint failed: likes.likeable_type, likes.likeable_id', true],
    'sqlite unique, extended code' => ['23000', 2067, 'UNIQUE constraint failed: likes.likeable_type, likes.likeable_id', true],
    'sqlite not null' => ['23000', 19, 'NOT NULL constraint failed: likes.liker_id', false],
    'sqlite check quoting the unique text' => ['23000', 19, "CHECK constraint failed: x = 'UNIQUE constraint failed: '", false],
    'sqlite locked' => ['HY000', 5, 'database is locked', false],
    'unique code with another sqlstate' => ['HY000', 1062, "Duplicate entry 'x' for key 'likes_unique_pair'", false],
    'sqlsrv duplicate key' => ['23000', 2627, "[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Violation of UNIQUE KEY constraint 'likes_unique_pair'.", true],
    'sqlsrv unique index' => ['23000', 2601, "[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Cannot insert duplicate key row in object 'dbo.likes' with unique index 'likes_unique_pair'.", true],
]);

test('bindings never make an error a unique violation', function () {
    // Laravel appends the statement with its bindings to the message.
    $exception = likesQueryException('23000', 1048, "Column 'liker_id' cannot be null", ["UNIQUE constraint failed: ' for key 'likes_unique_pair'"]);

    expect($exception->getMessage())->toContain('likes_unique_pair')
        ->and(LikeManager::isUniqueViolation($exception))->toBeFalse()
        ->and(LikeManager::isPairViolation($exception, 'likes'))->toBeFalse();
});

test('only deadlocks are recognized', function (string $sqlState, ?int $driverCode, string $message, bool $deadlock) {
    expect(LikeManager::isDeadlock(likesQueryException($sqlState, $driverCode, $message)))->toBe($deadlock);
})->with([
    'mysql deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', true],
    'mysql lock wait timeout' => ['HY000', 1205, 'Lock wait timeout exceeded', false],
    'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x'", false],
    'pgsql deadlock' => ['40P01', 7, 'ERROR: deadlock detected', true],
    'pgsql serialization failure' => ['40001', 7, 'ERROR: could not serialize access', true],
    'pgsql unique violation' => ['23505', 7, 'ERROR: duplicate key value', false],
    'sqlite locked' => ['HY000', 5, 'database is locked', false],
    'sqlsrv deadlock victim' => ['40001', 1205, '[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Transaction was deadlocked', true],
]);

test('only snapshot conflicts are recognized', function (string $sqlState, int|string|null $driverCode, string $message, bool $conflict) {
    $pdo = new PDOException('SQLSTATE['.$sqlState.']: General error: '.$message);
    $pdo->errorInfo = [$sqlState, $driverCode, $message];

    // The bindings Laravel appends to the message never count.
    $exception = new QueryException('testing', 'insert into "likes" values (?)', ['1020'], $pdo);

    expect(LikeManager::isSnapshotConflict($exception))->toBe($conflict);
})->with([
    'mariadb record changed' => ['HY000', 1020, "Record has changed since last read in table 'likes'", true],
    'driver code as a string' => ['HY000', '1020', "Record has changed since last read in table 'likes'", true],
    'mysql deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', false],
    'pgsql error 1020 in the text only' => ['22P02', 7, 'ERROR:  invalid input syntax: 1020', false],
    'no driver code' => ['HY000', null, 'General error: 1020', false],
]);

test('only the pair index is recognized', function (string $sqlState, int $driverCode, string $message, bool $pair) {
    expect(LikeManager::isPairViolation(likesQueryException($sqlState, $driverCode, $message), 'likes'))->toBe($pair);
})->with([
    'mysql 5.7 and mariadb' => ['23000', 1062, "Duplicate entry 'P-1-U-1' for key 'likes_unique_pair'", true],
    'mysql 8' => ['23000', 1062, "Duplicate entry 'P-1-U-1' for key 'likes.likes_unique_pair'", true],
    'mysql, a value quoting the index' => ['23000', 1062, "Duplicate entry 'x' for key 'likes_unique_pair'-1' for key 'likes_one_per_liker'", false],
    'pgsql' => ['23505', 7, "ERROR:  duplicate key value violates unique constraint \"likes_unique_pair\"\nDETAIL:  Key (likeable_type)=(x) already exists.", true],
    'pgsql, a value quoting the index' => ['23505', 7, "ERROR:  duplicate key value violates unique constraint \"likes_one_per_liker\"\nDETAIL:  Key (liker_type)=(constraint \"likes_unique_pair\") already exists.", false],
    'sqlsrv' => ['23000', 2601, "[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Cannot insert duplicate key row in object 'dbo.likes' with unique index 'likes_unique_pair'. The duplicate key value is (x).", true],
    'sqlsrv, a value quoting the index' => ['23000', 2601, "[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Cannot insert duplicate key row in object 'dbo.likes' with unique index 'likes_one_per_liker'. The duplicate key value is (with unique index 'likes_unique_pair'.).", false],
    'another index' => ['23000', 1062, "Duplicate entry 'x' for key 'likes_one_per_liker'", false],
    'a longer index name' => ['23000', 1062, "Duplicate entry 'x' for key 'old_likes_unique_pair'", false],
    'not a unique violation' => ['23000', 1048, "Column 'likes_unique_pair' cannot be null", false],
    'sqlite lists columns' => ['23000', 19, 'UNIQUE constraint failed: likes.likeable_type, likes.likeable_id', false],
]);

test('the driver text is read from the pdo message without error info', function () {
    $pdo = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'likes_unique_pair'", 23000);
    $exception = new QueryException('testing', 'insert into "likes" ...', ["' for key 'likes_one_per_liker'"], $pdo);
    $exception->errorInfo = ['23000', 1062];

    expect(LikeManager::isPairViolation($exception, 'likes'))->toBeTrue();
});

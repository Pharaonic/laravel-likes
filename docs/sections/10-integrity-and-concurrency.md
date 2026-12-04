## Integrity and Concurrency

### The unique index

The `likes_unique_pair` index on (`likeable_type`, `likeable_id`, `liker_type`, `liker_id`) is what keeps a pair to one row. The package never reads first and writes second: `like()` inserts the row, and when the index refuses it because the pair already has one, `like()` returns false. Two requests that like the same post at the same moment therefore get `true` and `false`, and the table holds one row.

Only a refusal by a unique index counts as "already liked", and only when the pair's row can then be read or, inside a transaction, when the database names the pair's own index (`likes_unique_pair`) as the one that refused it. Every other database error is thrown: a missing table, a lost connection, a `NOT NULL` failure, or a unique index of your own that refused the row.

Inside a transaction the insert runs in a savepoint, so a refused insert doesn't abort your transaction on PostgreSQL. A like another request committed after your transaction started still counts as "already liked": on MySQL and MariaDB, whose transactions read from a snapshot, a plain read misses that row, so `like()` and `likeBy()` rely on the refusal of the pair's own unique index and return false.

`toggleLike()` has to delete that like, so it reads it with a locking read. On MariaDB 11.6 and later (`innodb_snapshot_isolation`, on by default), changing a row committed after your transaction's snapshot fails with error 1020, `Record has changed since last read`, and MariaDB rolls the whole transaction back, as it does for a deadlock. Run the transaction again, with retries, as below.

### Deadlocks

On MySQL and MariaDB, a like and an unlike (or two toggles) of the same pair at the same moment can make InnoDB roll back one of the statements to break a deadlock. Outside a transaction, the package runs that statement again, after a short random pause that grows with each run, up to five runs in all, so the call still returns its normal result. MariaDB's error 1020 is retried the same way, and every reason to run the statement again shares those five runs. Errors are recognized from the driver's error code and SQLSTATE, never from the message. Inside your own transaction, the database has already rolled the whole transaction back, so the deadlock reaches you; run the transaction with retries:

```php
DB::transaction(function () use ($user, $post) {
    $user->like($post);
    // ...
}, 3);
```

### Removing

`unlike()` reads the pair's like and deletes it by id. The call that deleted the row returns true and dispatches `LikeRemoved`; a simultaneous `unlike()` deletes nothing and returns false.

### Toggling under concurrency

`toggleLike()` inserts first: when the insert works, the pair is now liked and the call returns true. When the pair already has a like, the call deletes it and returns false. No lock is held between the two steps.

What is guaranteed:

- the table never holds two rows for a pair;
- every call returns the state it left the pair in;
- events are dispatched only for changes the call made.

What is not: two toggles of the same pair at the same moment are not serialized. Starting from "liked", both may delete the same like, so the pair ends up not liked instead of liked again. When a user's intent matters, as in a like button, send the state the user wants and call `like()` or `unlike()`.

### Tested databases

The test suite runs on SQLite, MySQL 8.4, MariaDB 11 and PostgreSQL 16, including tests that start several PHP processes, each with its own connection, liking, unliking or toggling the same pair at the same moment. On SQLite the database file serializes those writes; MySQL, MariaDB and PostgreSQL run them in parallel.

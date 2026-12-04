<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Likes\Events\LikeCreated;
use Pharaonic\Laravel\Likes\Models\Like;
use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;

test('a like written by another connection is reported as already liked', function () {
    $this->useSharedDatabase();
    $user = User::create();
    $post = Post::create();

    // A second, independent connection to the same database, as another request would have.
    $this->app['config']->set('database.connections.other', $this->app['config']->get('database.connections.testing'));
    DB::connection('other')->table('likes')->insert([
        'liker_type' => User::class,
        'liker_id' => (string) $user->getKey(),
        'likeable_type' => Post::class,
        'likeable_id' => (string) $post->getKey(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ]);
    DB::disconnect('other');

    Event::fake([LikeCreated::class]);

    // like() does not read first: the insert hits the unique index.
    $this->assertFalse($user->like($post));
    $this->assertSame(1, Like::query()->count());
    Event::assertNotDispatched(LikeCreated::class);
});

/**
 * Skip on SQLite, which lets one connection write at a time.
 */
function skipLikesOnSqlite(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('SQLite lets one connection write at a time.');
    }
}

function likesOnMariaDb(): bool
{
    $version = DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);

    return is_string($version) && str_contains($version, 'MariaDB');
}

/**
 * Commit the pair's like from a second connection, as another request would.
 */
function likeFromAnotherConnection(User $user, Post $post): void
{
    config()->set('database.connections.other', config('database.connections.testing'));

    DB::connection('other')->table('likes')->insert([
        'liker_type' => User::class,
        'liker_id' => (string) $user->getKey(),
        'likeable_type' => Post::class,
        'likeable_id' => (string) $post->getKey(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ]);
}

test('a like committed during the callers transaction is found, not thrown', function () {
    skipLikesOnSqlite();

    $user = User::create();
    $post = Post::create();

    DB::transaction(function () use ($user, $post) {
        // MySQL and MariaDB (REPEATABLE READ) take the transaction's snapshot at its first read.
        $this->assertFalse($user->hasLiked($post));
        likeFromAnotherConnection($user, $post);

        // MariaDB 11.6+ rolled the whole transaction back here (error 1020) when it
        // took a locking read through the liker index to find the committed like.
        $this->assertFalse($user->like($post));
        $this->assertFalse($post->likeBy($user));
        $this->assertSame(1, Post::query()->count());
    });
    DB::disconnect('other');

    $this->assertTrue($user->hasLiked($post));
    $this->assertSame(1, Like::query()->count());
});

test('toggling a like committed during the callers transaction', function () {
    skipLikesOnSqlite();

    $user = User::create();
    $post = Post::create();

    try {
        DB::transaction(function () use ($user, $post) {
            $this->assertFalse($user->hasLiked($post));
            likeFromAnotherConnection($user, $post);

            // toggleLike() has to delete that like, so it needs its row.
            $this->assertFalse($user->toggleLike($post));
        });
    } catch (QueryException $exception) {
        // MariaDB 11.6+ (innodb_snapshot_isolation) refuses to change a row
        // committed after the transaction's snapshot: error 1020, and the
        // transaction is rolled back, as with a deadlock. Run it again.
        $this->assertTrue(likesOnMariaDb(), $exception->getMessage());
        $this->assertStringContainsString('1020', $exception->getMessage());
        DB::disconnect('other');

        $this->assertTrue($user->hasLiked($post));

        return;
    }

    DB::disconnect('other');

    $this->assertFalse($user->hasLiked($post));
    $this->assertSame(0, Like::query()->count());
});

test('a violation of another unique index is not swallowed', function () {
    Schema::table('likes', function (Blueprint $table) {
        $table->unique(['liker_type', 'liker_id'], 'likes_one_per_liker');
    });

    $user = User::create();
    $this->assertTrue($user->like(Post::create()));

    $this->expectException(QueryException::class);

    $user->like(Post::create());
});

test('a value naming the pair index does not disguise another violation', function () {
    // The error message also holds the statement's bindings: a morph type
    // (or key) quoting the pair index must not pass for the pair's own refusal.
    Relation::morphMap(["x' for key 'likes_unique_pair'" => User::class, 'post' => Post::class]);

    Schema::table('likes', function (Blueprint $table) {
        $table->unique(['liker_type', 'liker_id'], 'likes_one_per_liker');
    });

    $user = User::create();
    $this->assertTrue($user->like(Post::create()));

    DB::beginTransaction();

    try {
        $user->like(Post::create());
        $this->fail('Another unique index was reported as "already liked".');
    } catch (QueryException $exception) {
        $this->assertStringContainsString('likes_unique_pair', $exception->getMessage());
    } finally {
        DB::rollBack();
    }

    $this->assertSame(1, Like::query()->count());
});

test('other database errors are not swallowed', function () {
    $user = User::create();
    $post = Post::create();
    Schema::drop('likes');

    foreach (['like', 'unlike', 'hasLiked', 'toggleLike'] as $method) {
        try {
            $user->{$method}($post);
            $this->fail("{$method}() hid a missing table.");
        } catch (QueryException $exception) {
            $this->assertStringContainsString('likes', $exception->getMessage());
        }
    }
});

test('an already liked pair leaves the callers transaction usable', function () {
    $user = User::create();
    $post = Post::create();
    $user->like($post);

    DB::transaction(function () use ($user, $post) {
        $this->assertFalse($user->like($post));
        $this->assertFalse($user->toggleLike($post));
        $this->assertTrue($user->like($post));
        $this->assertSame(1, Post::query()->count());
    });

    $this->assertTrue($user->hasLiked($post));
});

test('a rolled back transaction rolls the like back', function () {
    $user = User::create();
    $post = Post::create();

    DB::beginTransaction();
    $this->assertTrue($user->like($post));
    DB::rollBack();

    $this->assertFalse($user->hasLiked($post));
});

test('a model event can cancel the insert', function () {
    Like::creating(function (Model $like) {
        return false;
    });

    Event::fake([LikeCreated::class]);
    $user = User::create();
    $post = Post::create();

    $this->assertFalse($user->like($post));
    $this->assertFalse($user->toggleLike($post));
    $this->assertSame(0, Like::query()->count());
    Event::assertNotDispatched(LikeCreated::class);
});

/**
 * Make the first $times inserts of a like fail as MySQL's deadlock victim,
 * or with the driver error given.
 *
 * @param  array{0: string, 1: int, 2: string}  $errorInfo
 */
function deadlockOnCreating(int $times, array $errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction']): stdClass
{
    $attempts = new stdClass;
    $attempts->count = 0;

    Like::creating(function () use ($attempts, $times, $errorInfo) {
        if (++$attempts->count > $times) {
            return;
        }

        $pdo = new PDOException('SQLSTATE['.$errorInfo[0].']: General error: '.$errorInfo[1].' '.$errorInfo[2]);
        $pdo->errorInfo = $errorInfo;

        throw new QueryException('testing', 'insert into `likes` ...', [], $pdo);
    });

    return $attempts;
}

test('a deadlock outside a transaction is retried', function () {
    $attempts = deadlockOnCreating(1);

    Event::fake([LikeCreated::class]);
    $user = User::create();
    $post = Post::create();

    expect($user->like($post))->toBeTrue()
        ->and($attempts->count)->toBe(2)
        ->and(Like::query()->count())->toBe(1);
    Event::assertDispatchedTimes(LikeCreated::class, 1);
});

test('a deadlock that keeps happening is thrown', function () {
    $attempts = deadlockOnCreating(PHP_INT_MAX);
    $user = User::create();
    $post = Post::create();

    expect(fn () => $user->like($post))->toThrow(QueryException::class, 'Deadlock found')
        ->and($attempts->count)->toBe(5)
        ->and(Like::query()->count())->toBe(0);
});

test('a snapshot conflict outside a transaction is retried', function () {
    $attempts = deadlockOnCreating(2, ['HY000', 1020, "Record has changed since last read in table 'likes'"]);

    Event::fake([LikeCreated::class]);
    $user = User::create();
    $post = Post::create();

    expect($user->like($post))->toBeTrue()
        ->and($attempts->count)->toBe(3)
        ->and(Like::query()->count())->toBe(1);
    Event::assertDispatchedTimes(LikeCreated::class, 1);
});

test('a deadlock inside a transaction is left to the caller', function () {
    $attempts = deadlockOnCreating(1);
    $user = User::create();
    $post = Post::create();

    DB::beginTransaction();

    try {
        // Laravel 11+ rethrows it as DeadlockException, so the caller's DB::transaction() retries.
        expect(fn () => $user->like($post))->toThrow(PDOException::class, 'Deadlock found');
    } finally {
        DB::rollBack();
    }

    expect($attempts->count)->toBe(1);
});

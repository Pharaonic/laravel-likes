<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Likes\Events\LikeCreated;
use Pharaonic\Laravel\Likes\Events\LikeRemoved;
use Pharaonic\Laravel\Likes\Models\Like;
use Pharaonic\Laravel\Likes\Support\Transactions;
use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;

// An application's tests that use RefreshDatabase run inside a transaction
// that never commits; the events still dispatch as if it were not there.

test('the test runs inside the refresh database transaction', function () {
    expect(DB::transactionLevel())->toBe(1);
});

test('events dispatch without a transaction of the test', function () {
    Event::fake([LikeCreated::class, LikeRemoved::class]);
    $user = User::create();
    $post = Post::create();
    $other = Post::create();

    expect($user->like($post))->toBeTrue()
        ->and($user->toggleLike($post))->toBeFalse()
        ->and($user->toggleLike($other))->toBeTrue()
        ->and($user->unlike($other))->toBeTrue();

    Event::assertDispatchedTimes(LikeCreated::class, 2);
    Event::assertDispatchedTimes(LikeRemoved::class, 2);
});

test('an unlike before any transaction event dispatches', function () {
    $user = User::create();
    $post = Post::create();
    Like::withoutLikeEvents(function () use ($user, $post) {
        $user->like($post);
    });

    // A fresh tracker has seen no transaction event yet: the unlike's
    // delete opens none, so the test's level must be recognized by itself.
    app()->forgetInstance(Transactions::class);
    Event::fake([LikeCreated::class, LikeRemoved::class]);

    expect($user->unlike($post))->toBeTrue();

    Event::assertDispatchedTimes(LikeRemoved::class, 1);
});

test('events wait for the outermost commit of the test', function () {
    $user = User::create();
    $post = Post::create();
    $levels = [];
    Event::listen(LikeCreated::class, function () use (&$levels) {
        $levels[] = DB::transactionLevel();
    });

    DB::transaction(function () use ($user, $post, &$levels) {
        DB::transaction(function () use ($user, $post) {
            $user->like($post);
        });

        expect($levels)->toBe([]);
    });

    expect($levels)->toBe([1]);
});

test('a rolled back transaction of the test dispatches nothing', function () {
    Event::fake([LikeCreated::class, LikeRemoved::class]);
    $user = User::create();
    $post = Post::create();

    expect(fn () => DB::transaction(function () use ($user, $post) {
        $user->like($post);

        throw new RuntimeException('roll back');
    }))->toThrow(RuntimeException::class, 'roll back');

    DB::beginTransaction();
    DB::transaction(function () use ($user, $post) {
        $user->like($post);
    });
    DB::rollBack();

    expect(Like::query()->count())->toBe(0);
    Event::assertNotDispatched(LikeCreated::class);
});

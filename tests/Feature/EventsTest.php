<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Likes\Events\LikeCreated;
use Pharaonic\Laravel\Likes\Events\LikeRemoved;
use Pharaonic\Laravel\Likes\Models\Like;
use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;

test('like created is dispatched once per inserted like', function () {
    Event::fake([LikeCreated::class, LikeRemoved::class]);

    $user = User::create();
    $post = Post::create();
    $user->like($post);
    $user->like($post);
    $post->likeBy($user);

    Event::assertDispatchedTimes(LikeCreated::class, 1);
    Event::assertDispatched(LikeCreated::class, function (LikeCreated $event) use ($user, $post) {
        return $event->liker->is($user)
            && $event->likeable->is($post)
            && $event->like->exists
            && $event->like->is(Like::query()->firstOrFail());
    });
    Event::assertNotDispatched(LikeRemoved::class);
});

test('like removed is dispatched once per deleted like', function () {
    $user = User::create();
    $post = Post::create();
    $user->like($post);
    $id = Like::query()->firstOrFail()->getKey();

    Event::fake([LikeCreated::class, LikeRemoved::class]);

    $user->unlike($post);
    $user->unlike($post);
    $post->unlikeBy($user);

    Event::assertDispatchedTimes(LikeRemoved::class, 1);
    Event::assertDispatched(LikeRemoved::class, function (LikeRemoved $event) use ($user, $post, $id) {
        return $event->liker->is($user)
            && $event->likeable->is($post)
            && $event->like->getKey() === $id
            && ! $event->like->exists;
    });
    Event::assertNotDispatched(LikeCreated::class);
});

test('toggle like dispatches the event of the change it made', function () {
    Event::fake([LikeCreated::class, LikeRemoved::class]);

    $user = User::create();
    $post = Post::create();

    $user->toggleLike($post);
    Event::assertDispatchedTimes(LikeCreated::class, 1);
    Event::assertNotDispatched(LikeRemoved::class);

    $user->toggleLike($post);
    Event::assertDispatchedTimes(LikeCreated::class, 1);
    Event::assertDispatchedTimes(LikeRemoved::class, 1);
});

test('listeners run after the write', function () {
    $counts = [];

    Event::listen(LikeCreated::class, function () use (&$counts) {
        $counts[] = Like::query()->count();
    });
    Event::listen(LikeRemoved::class, function () use (&$counts) {
        $counts[] = Like::query()->count();
    });

    $user = User::create();
    $post = Post::create();
    $user->like($post);
    $user->unlike($post);

    $this->assertSame([1, 0], $counts);
});

test('cleanup on delete dispatches no like removed', function () {
    $post = Post::create();
    User::create()->like($post);

    Event::fake([LikeRemoved::class]);
    $post->delete();

    Event::assertNotDispatched(LikeRemoved::class);
    $this->assertSame(0, Like::query()->count());
});

/**
 * Record each like event and the transaction level it was dispatched at.
 */
function recordLikeEvents(): stdClass
{
    $seen = new stdClass;
    $seen->names = [];
    $seen->levels = [];

    $record = function (object $event) use ($seen) {
        $seen->names[] = get_class($event);
        $seen->levels[] = DB::connection()->transactionLevel();
    };

    Event::listen(LikeCreated::class, $record);
    Event::listen(LikeRemoved::class, $record);

    return $seen;
}

test('events wait for the outermost commit', function () {
    $user = User::create();
    $post = Post::create();
    $seen = recordLikeEvents();

    DB::transaction(function () use ($user, $post, $seen) {
        $user->like($post);

        DB::transaction(function () use ($user, $post) {
            $user->like(Post::create());
            $post->unlikeBy($user);
        });

        expect($seen->names)->toBe([]);
    });

    expect($seen->names)->toBe([LikeCreated::class, LikeCreated::class, LikeRemoved::class])
        ->and($seen->levels)->toBe([0, 0, 0]);
});

test('a rolled back transaction dispatches nothing', function () {
    $user = User::create();
    $post = Post::create();
    $user->like($post);
    $seen = recordLikeEvents();

    try {
        DB::transaction(function () use ($user, $post) {
            $user->unlike($post);
            $user->like(Post::create());

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException $exception) {
    }

    expect($seen->names)->toBe([])
        ->and($user->hasLiked($post))->toBeTrue();
});

test('an inner commit followed by an outer rollback dispatches nothing', function () {
    $user = User::create();
    $post = Post::create();
    $seen = recordLikeEvents();

    DB::beginTransaction();
    DB::transaction(function () use ($user, $post) {
        $user->like($post);
    });
    DB::rollBack();

    expect($seen->names)->toBe([])
        ->and(Like::query()->count())->toBe(0);

    // Nothing left behind reaches a later commit.
    DB::transaction(function () use ($user) {
        $user->like(Post::create());
    });
    expect($seen->names)->toBe([LikeCreated::class]);
});

test('a rolled back savepoint drops only its own events', function () {
    $user = User::create();
    $first = Post::create();
    $second = Post::create();
    $seen = recordLikeEvents();

    DB::transaction(function () use ($user, $first, $second) {
        $user->like($first);

        try {
            DB::transaction(function () use ($user, $second) {
                $user->like($second);

                throw new RuntimeException('inner rolled back');
            });
        } catch (RuntimeException $exception) {
        }
    });

    expect($seen->names)->toBe([LikeCreated::class])
        ->and($user->hasLiked($first))->toBeTrue()
        ->and($user->hasLiked($second))->toBeFalse();
});

test('the events option turns the events off', function () {
    $this->app['config']->set('pharaonic.likes.events', false);
    $seen = recordLikeEvents();

    $user = User::create();
    $post = Post::create();

    expect($user->like($post))->toBeTrue()
        ->and($user->unlike($post))->toBeTrue()
        ->and($seen->names)->toBe([]);
});

test('without like events suppresses only inside the callback', function () {
    $seen = recordLikeEvents();
    $user = User::create();
    $post = Post::create();

    $result = Like::withoutLikeEvents(function () use ($user, $post) {
        $user->like($post);

        Like::withoutLikeEvents(function () use ($user, $post) {
            $user->unlike($post);
        });

        return $user->toggleLike($post);
    });

    expect($result)->toBeTrue()
        ->and($seen->names)->toBe([]);

    $user->unlike($post);
    expect($seen->names)->toBe([LikeRemoved::class]);
});

test('without like events restores the state when the callback throws', function () {
    $seen = recordLikeEvents();

    expect(fn () => Like::withoutLikeEvents(function () {
        throw new RuntimeException('failed');
    }))->toThrow(RuntimeException::class, 'failed');

    User::create()->like(Post::create());
    expect($seen->names)->toBe([LikeCreated::class]);
});

test('a suppressed change stays silent when its transaction commits later', function () {
    $seen = recordLikeEvents();
    $user = User::create();

    DB::transaction(function () use ($user) {
        Like::withoutLikeEvents(function () use ($user) {
            $user->like(Post::create());
        });

        $user->like(Post::create());
    });

    expect($seen->names)->toBe([LikeCreated::class]);
});

test('without like events leaves other events alone', function () {
    $created = 0;
    Like::created(function () use (&$created) {
        $created++;
    });
    $posts = 0;
    Event::listen('eloquent.created: '.Post::class, function () use (&$posts) {
        $posts++;
    });

    Like::withoutLikeEvents(function () {
        User::create()->like(Post::create());
    });

    expect($created)->toBe(1)
        ->and($posts)->toBe(1);
});

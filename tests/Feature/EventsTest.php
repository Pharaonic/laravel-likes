<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Likes\Events\LikeCreated;
use Pharaonic\Laravel\Likes\Events\LikeRemoved;
use Pharaonic\Laravel\Likes\Models\Like;
use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;
use Pharaonic\Laravel\Likes\Tests\TestCase;
use RuntimeException;

class EventsTest extends TestCase
{
    public function test_like_created_is_dispatched_once_per_inserted_like(): void
    {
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
    }

    public function test_like_removed_is_dispatched_once_per_deleted_like(): void
    {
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
    }

    public function test_toggle_like_dispatches_the_event_of_the_change_it_made(): void
    {
        Event::fake([LikeCreated::class, LikeRemoved::class]);

        $user = User::create();
        $post = Post::create();

        $user->toggleLike($post);
        Event::assertDispatchedTimes(LikeCreated::class, 1);
        Event::assertNotDispatched(LikeRemoved::class);

        $user->toggleLike($post);
        Event::assertDispatchedTimes(LikeCreated::class, 1);
        Event::assertDispatchedTimes(LikeRemoved::class, 1);
    }

    public function test_listeners_run_after_the_write(): void
    {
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
    }

    public function test_cleanup_on_delete_dispatches_no_like_removed(): void
    {
        $post = Post::create();
        User::create()->like($post);

        Event::fake([LikeRemoved::class]);
        $post->delete();

        Event::assertNotDispatched(LikeRemoved::class);
        $this->assertSame(0, Like::query()->count());
    }

    public function test_events_wait_for_the_outermost_commit(): void
    {
        $user = User::create();
        $post = Post::create();
        $seen = $this->recordEvents();

        DB::transaction(function () use ($user, $post, $seen) {
            $user->like($post);

            DB::transaction(function () use ($user, $post) {
                $user->like(Post::create());
                $post->unlikeBy($user);
            });

            $this->assertSame([], $seen->names, 'An inner commit dispatched the events.');
        });

        $this->assertSame([LikeCreated::class, LikeCreated::class, LikeRemoved::class], $seen->names);
        $this->assertSame([0, 0, 0], $seen->levels, 'A listener ran inside the transaction.');
    }

    public function test_a_rolled_back_transaction_dispatches_nothing(): void
    {
        $user = User::create();
        $post = Post::create();
        $user->like($post);
        $seen = $this->recordEvents();

        try {
            DB::transaction(function () use ($user, $post) {
                $user->unlike($post);
                $user->like(Post::create());

                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException $exception) {
        }

        $this->assertSame([], $seen->names);
        $this->assertTrue($user->hasLiked($post));
    }

    public function test_an_inner_commit_followed_by_an_outer_rollback_dispatches_nothing(): void
    {
        $user = User::create();
        $post = Post::create();
        $seen = $this->recordEvents();

        DB::beginTransaction();
        DB::transaction(function () use ($user, $post) {
            $user->like($post);
        });
        DB::rollBack();

        $this->assertSame([], $seen->names);
        $this->assertSame(0, Like::query()->count());

        // Nothing left behind reaches a later commit.
        DB::transaction(function () use ($user) {
            $user->like(Post::create());
        });
        $this->assertSame([LikeCreated::class], $seen->names);
    }

    public function test_a_rolled_back_savepoint_drops_only_its_own_events(): void
    {
        $user = User::create();
        $first = Post::create();
        $second = Post::create();
        $seen = $this->recordEvents();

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

        $this->assertSame([LikeCreated::class], $seen->names);
        $this->assertTrue($user->hasLiked($first));
        $this->assertFalse($user->hasLiked($second));
    }

    public function test_the_events_option_turns_the_events_off(): void
    {
        $this->app['config']->set('pharaonic.likes.events', false);
        $seen = $this->recordEvents();

        $user = User::create();
        $post = Post::create();

        $this->assertTrue($user->like($post));
        $this->assertTrue($user->unlike($post));
        $this->assertSame([], $seen->names);
    }

    public function test_without_like_events_suppresses_only_inside_the_callback(): void
    {
        $seen = $this->recordEvents();
        $user = User::create();
        $post = Post::create();

        $result = Like::withoutLikeEvents(function () use ($user, $post) {
            $user->like($post);

            Like::withoutLikeEvents(function () use ($user, $post) {
                $user->unlike($post);
            });

            return $user->toggleLike($post);
        });

        $this->assertTrue($result);
        $this->assertSame([], $seen->names);

        $user->unlike($post);
        $this->assertSame([LikeRemoved::class], $seen->names);
    }

    public function test_without_like_events_restores_the_state_when_the_callback_throws(): void
    {
        $seen = $this->recordEvents();

        try {
            Like::withoutLikeEvents(function () {
                throw new RuntimeException('failed');
            });
            $this->fail('The exception was swallowed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('failed', $exception->getMessage());
        }

        User::create()->like(Post::create());
        $this->assertSame([LikeCreated::class], $seen->names);
    }

    public function test_a_suppressed_change_stays_silent_when_its_transaction_commits_later(): void
    {
        $seen = $this->recordEvents();
        $user = User::create();

        DB::transaction(function () use ($user) {
            Like::withoutLikeEvents(function () use ($user) {
                $user->like(Post::create());
            });

            $user->like(Post::create());
        });

        $this->assertSame([LikeCreated::class], $seen->names);
    }

    public function test_without_like_events_leaves_other_events_alone(): void
    {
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

        $this->assertSame(1, $created);
        $this->assertSame(1, $posts);
    }

    /**
     * Record each like event and the transaction level it was dispatched at.
     */
    private function recordEvents(): object
    {
        $seen = new class
        {
            /** @var array<int, string> */
            public array $names = [];

            /** @var array<int, int> */
            public array $levels = [];
        };

        $record = function (object $event) use ($seen) {
            $seen->names[] = get_class($event);
            $seen->levels[] = DB::connection()->transactionLevel();
        };

        Event::listen(LikeCreated::class, $record);
        Event::listen(LikeRemoved::class, $record);

        return $seen;
    }
}

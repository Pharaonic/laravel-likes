<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Tests\Feature;

use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;
use Pharaonic\Laravel\Likes\Tests\TestCase;

/**
 * The examples of README.md and docs/, run as written.
 */
class DocsExamplesTest extends TestCase
{
    public function test_the_readme_usage(): void
    {
        $user = User::create();
        $post = Post::create();

        $this->assertTrue($user->like($post));
        $this->assertFalse($user->like($post));
        $this->assertTrue($user->hasLiked($post));
        $this->assertTrue($user->unlike($post));
        $this->assertTrue($user->toggleLike($post));

        $this->assertFalse($post->likeBy($user));
        $this->assertTrue($post->unlikeBy($user));
        $this->assertFalse($post->likedBy($user));

        $user->like($post);
        $posts = Post::withCount('likes')->with('likes.liker')->get();
        $this->assertSame(1, (int) $posts->first()->likes_count);
        $this->assertTrue($posts->first()->likes->first()->liker->is($user));

        $this->assertSame(1, Post::whereLikedBy($user)->latest()->paginate()->total());
        $this->assertTrue($user->givenLikes()->with('likeable')->latest()->get()->first()->likeable->is($post));
    }

    public function test_the_feed_example(): void
    {
        $viewer = User::create();
        $liked = Post::create();
        Post::create();
        $viewer->like($liked);
        User::create()->like($liked);

        $posts = Post::withCount([
            'likes',
            'likes as liked_by_me' => function ($query) use ($viewer) {
                $query->whereLiker($viewer);
            },
        ])->oldest('id')->paginate(20);

        $this->assertSame([2, 0], $posts->getCollection()->pluck('likes_count')->map(fn ($value): int => (int) $value)->all());
        $this->assertSame([1, 0], $posts->getCollection()->pluck('liked_by_me')->map(fn ($value): int => (int) $value)->all());
    }

    public function test_users_who_like_each_other(): void
    {
        $alice = User::create();
        $bob = User::create();

        $alice->like($bob);

        $this->assertTrue($bob->likes()->with('liker')->get()->first()->liker->is($alice));
        $this->assertSame(1, $alice->givenLikes()->count());
        $this->assertSame([(int) $bob->getKey()], User::whereLikedBy($alice)->pluck('id')->map(fn ($value): int => (int) $value)->all());
    }
}

<?php

declare(strict_types=1);

use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;

// The examples of README.md and docs/, run as written.

test('the readme usage', function () {
    $user = User::create();
    $post = Post::create();

    expect($user->like($post))->toBeTrue()
        ->and($user->like($post))->toBeFalse()
        ->and($user->hasLiked($post))->toBeTrue()
        ->and($user->unlike($post))->toBeTrue()
        ->and($user->toggleLike($post))->toBeTrue();

    expect($post->likeBy($user))->toBeFalse()
        ->and($post->unlikeBy($user))->toBeTrue()
        ->and($post->likedBy($user))->toBeFalse();

    $user->like($post);
    $posts = Post::withCount('likes')->with('likes.liker')->get();
    expect((int) $posts->first()->likes_count)->toBe(1)
        ->and($posts->first()->likes->first()->liker->is($user))->toBeTrue();

    expect(Post::whereLikedBy($user)->latest()->paginate()->total())->toBe(1)
        ->and($user->givenLikes()->with('likeable')->latest()->get()->first()->likeable->is($post))->toBeTrue();
});

test('the feed example', function () {
    $viewer = User::create();
    $liked = Post::create();
    Post::create();
    $viewer->like($liked);
    User::create()->like($liked);

    $posts = Post::withCount([
        'likes',
        'likes as liked_by_me' => fn ($query) => $query->whereLiker($viewer),
    ])->oldest('id')->paginate(20);

    expect($posts->getCollection()->pluck('likes_count')->map(fn ($value): int => (int) $value)->all())->toBe([2, 0])
        ->and($posts->getCollection()->pluck('liked_by_me')->map(fn ($value): int => (int) $value)->all())->toBe([1, 0]);
});

test('users who like each other', function () {
    $alice = User::create();
    $bob = User::create();

    $alice->like($bob);

    expect($bob->likes()->with('liker')->get()->first()->liker->is($alice))->toBeTrue()
        ->and($alice->givenLikes()->count())->toBe(1)
        ->and(User::whereLikedBy($alice)->pluck('id')->map(fn ($value): int => (int) $value)->all())->toBe([(int) $bob->getKey()]);
});

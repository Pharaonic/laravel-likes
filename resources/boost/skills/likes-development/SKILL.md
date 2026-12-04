---
name: likes-development
description: Add likes between Eloquent models with pharaonic/laravel-likes, covering the CanLike and HasLikes traits, like, unlike and toggle results, relations, counts and filters in SQL, morph maps and key types, events, deletes, concurrency and testing. Use when letting users like posts, comments or other models, showing like counts or the viewer's like, or testing code that likes.
---

# Laravel Likes Development

## When to use this skill

Use this skill when a model likes another (a user liking a post, a team liking a product), when showing like counts or whether the viewer liked something, when listing what a model liked, or when testing code that likes.

## Setup

- `composer require pharaonic/laravel-likes`, then `php artisan migrate`: the provider is auto-discovered and the package migration creates the `likes` table.
- `php artisan vendor:publish --tag=likes-config` creates `config/pharaonic/likes.php`. Set `table` before migrating: changing it later does not rename the table. The migration stops when the table already exists (for example the `likes` table of `pharaonic/laravel-users`).
- `--tag=likes-migrations` copies the migration under the same file name; `--tag=likes-translations` the English and Arabic messages (namespace `likes`).

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Pharaonic\Laravel\Likes\Concerns\CanLike;
use Pharaonic\Laravel\Likes\Concerns\HasLikes;

class User extends Authenticatable
{
    use CanLike;   // the model that likes
}

class Post extends Model
{
    use HasLikes;  // the model that is liked
}
```

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `pharaonic.likes.table` | `likes` | The table the migration creates and the `Like` model uses. |
| `pharaonic.likes.events` | `true` | Dispatch `LikeCreated` and `LikeRemoved`. |
| `pharaonic.likes.cleanup_on_delete` | `true` | Delete a model's given and received likes when it is deleted; a soft delete always keeps them. |

## Writing

`CanLike` methods (the liker calls them):

```php
$user->like($post);        // bool: true when this call created the like, false when it existed
$user->unlike($post);      // bool: true when this call removed it, false when there was none
$user->toggleLike($post);  // bool: the new state, true when liked after the call
```

`HasLikes` has the same writes from the other side: `$post->likeBy($user)`, `$post->unlikeBy($user)`.

- `like()` and `unlike()` are idempotent and report whether the table changed, not the state; use `hasLiked()` for the state.
- `toggleLike()` is not idempotent, and two toggles of the same pair at the same moment are not serialized. For a like button, send the state the user wants and call `like()` or `unlike()`.
- An unsaved model, a key longer than 64 characters or a morph type longer than 191 throws `InvalidArgumentException` before anything is written. With `Relation::enforceMorphMap()`, an unmapped model throws `ClassMorphViolationException`.
- Every other database error is thrown as `QueryException`; a duplicate of the pair is never an error.

## Reading

```php
$user->hasLiked($post);                  // false for unsaved models
$post->likedBy($user);                   // the same check from the liked model
$post->likes();                          // MorphMany of Like received
$user->givenLikes();                     // MorphMany of Like given
Post::whereLikedBy($user)->paginate();   // the posts the user likes
```

`Pharaonic\Laravel\Likes\Models\Like` has `liker()` and `likeable()` (`MorphTo`), the scopes `whereLiker($model)` and `whereLikeable($model)`, and the columns `liker_type`, `liker_id`, `likeable_type`, `likeable_id` and timestamps.

## Counts and lists without N+1

```php
$posts = Post::withCount([
    'likes',
    'likes as liked_by_me' => fn ($query) => $query->whereLiker($request->user()),
])->latest()->paginate();

$post->likes_count;          // 12
(bool) $post->liked_by_me;   // whether the viewer liked it

Post::with('likes.liker')->get();
$user->givenLikes()->with('likeable')->latest()->get();
```

Use `likes()->count()` or `withCount('likes')`; `$post->likes->count()` loads every like. There is no `likes_count` accessor. Calling `hasLiked()` per row of a page runs one query per row.

## Morph maps and keys

- `liker_type` and `likeable_type` store `getMorphClass()`: register a morph map before storing likes, since stored class names are not rewritten.
- `liker_id` and `likeable_id` are strings (`varchar(64)`), so integer, UUID and ULID models share the table.
- The table has no foreign keys and lives on the default connection, in the same database as your models.

## Events

| Event | When | Properties |
| --- | --- | --- |
| `Pharaonic\Laravel\Likes\Events\LikeCreated` | `like()`, `likeBy()` or `toggleLike()` inserted the like | `like`, `liker`, `likeable` |
| `Pharaonic\Laravel\Likes\Events\LikeRemoved` | `unlike()`, `unlikeBy()` or `toggleLike()` deleted the like | `like` (`exists` false), `liker`, `likeable` |

They are dispatched once the outermost transaction on the likes connection commits, dropped when it rolls back, and never for no-ops or the cleanup on delete. `Like::withoutLikeEvents(callable)` silences the changes made in the callback and returns its result; `events => false` turns them all off. The removal deletes with a query, so the `Like` model's `deleting` and `deleted` events do not fire.

## Deletes

- Deleting a model with `CanLike` or `HasLikes` deletes its likes (`cleanup_on_delete`); a soft delete keeps them and `forceDelete()` removes them.
- Query deletes (`Post::where(...)->delete()`), `DB::table()` and `truncate()` skip the cleanup: delete the likes with `Like::where('likeable_type', (new Post)->getMorphClass())->whereIn('likeable_id', $ids->map(fn ($id) => (string) $id))->delete()`.

## Concurrency

- The `{table}_unique_pair` index keeps one row per pair; two simultaneous `like()` calls return `true` and `false`.
- Outside a transaction, a deadlock or MariaDB's error 1020 is retried, up to five runs with a short random pause. Inside your own `DB::transaction()` it reaches you: pass attempts to `DB::transaction()` to retry.

## Testing

- Use your normal database tests with `RefreshDatabase`: the transaction it opens around a test does not hold the events back.
- Fake only the like events, `Event::fake([LikeCreated::class])`, then `Event::assertDispatched(LikeCreated::class)`.
- Assert on exception classes, not messages: they are translated (`likes::messages.*`).
- Create saved models first; the writes throw for unsaved ones.

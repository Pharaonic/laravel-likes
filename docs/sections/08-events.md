## Events

The package dispatches two events, only when a call actually changed the table:

| Event | Dispatched by | Not dispatched |
| --- | --- | --- |
| `Pharaonic\Laravel\Likes\Events\LikeCreated` | `like()`, `likeBy()`, `toggleLike()` when they insert the like | When the like already existed |
| `Pharaonic\Laravel\Likes\Events\LikeRemoved` | `unlike()`, `unlikeBy()`, `toggleLike()` when they delete the like | When there was no like, and for the cleanup on delete |

Both have three public properties: `$like` (the `Like` row), `$liker`, and `$likeable`. In `LikeRemoved`, `$like` is the deleted row, with `exists` false.

```php title="app/Listeners/NotifyAuthor.php"
namespace App\Listeners;

use App\Notifications\PostLiked;
use Pharaonic\Laravel\Likes\Events\LikeCreated;

class NotifyAuthor
{
    public function handle(LikeCreated $event)
    {
        if ($event->likeable instanceof \App\Models\Post) {
            $event->likeable->author->notify(new PostLiked($event->liker));
        }
    }
}
```

Laravel discovers the listener in `app/Listeners` from the `LikeCreated` type of its `handle()` method. To register it yourself, add it in a service provider:

```php title="app/Providers/AppServiceProvider.php"
use App\Listeners\NotifyAuthor;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Likes\Events\LikeCreated;

public function boot(): void
{
    Event::listen(LikeCreated::class, NotifyAuthor::class);
}
```

### When listeners run

Outside a database transaction, the events are dispatched right after the insert or delete. Inside one, they wait until the outermost transaction on the likes connection commits, so a listener only ever sees likes that were committed:

```php
DB::transaction(function () use ($user, $post) {
    $user->like($post);      // LikeCreated waits

    $post->publish();
});                          // LikeCreated is dispatched here
```

When the transaction rolls back, the events of the likes it created or removed are dropped. A nested transaction (a savepoint) that rolls back drops only its own events; one that commits keeps them waiting for the outermost commit.

### Tests with RefreshDatabase

`RefreshDatabase` runs each test inside a transaction that it opens without Laravel's transaction events and never commits. The package does not count it: the events of a test are dispatched as if it were not there, right after a change made outside the test's own transactions, and when the test's outermost `DB::transaction()` commits otherwise. So `Event::assertDispatched()` sees them.

```php
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Likes\Events\LikeCreated;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_like_dispatches_its_event(): void
    {
        Event::fake([LikeCreated::class]);
        $user = User::factory()->create();
        $post = Post::factory()->create();

        $user->like($post);

        Event::assertDispatched(LikeCreated::class);
    }
}
```

Fake only the like events, as above: `Event::fake()` without a list also takes Laravel's transaction events from a connection opened after it, so the package cannot tell its transactions apart and dispatches the like events right away, even inside a transaction that later rolls back.

### Turning events off

Set `events` to false in `config/pharaonic/likes.php` to never dispatch them.

To create or remove likes without events for one piece of work, such as an import, wrap it in `Like::withoutLikeEvents()`. It returns what the callback returns:

```php
use Pharaonic\Laravel\Likes\Models\Like;

$imported = Like::withoutLikeEvents(function () use ($rows) {
    foreach ($rows as $row) {
        User::find($row['user'])->like(Post::find($row['post']));
    }

    return count($rows);
});
```

- Scopes nest, and the previous state comes back when the callback throws.
- The decision is taken when the like is created or removed: a like created inside the scope stays silent even when its transaction commits after the scope ended.
- Only `LikeCreated` and `LikeRemoved` are affected. Laravel's own events, the `Like` model's Eloquent events and other packages' events still fire.

### Model events

`LikeCreated` comes with the `Like` model's own `creating` and `created` events, because the like is saved through Eloquent; a `creating` listener that returns false cancels the like, and `like()` then returns false. The removal deletes the row with a query, so the `Like` model's `deleting` and `deleted` events do not fire. Listen to `LikeRemoved` instead.

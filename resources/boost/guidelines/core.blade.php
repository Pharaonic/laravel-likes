## Laravel Likes (pharaonic/laravel-likes)

Polymorphic likes between any two Eloquent models, one row per liker and likeable pair, kept unique by a database index. The `likes-development` skill holds the full API, events and testing; it is a Boost 2 addition, and Boost 1, the release for Laravel 10, installs this guideline only.

### Conventions

- `Pharaonic\Laravel\Likes\Concerns\CanLike` goes on the model that likes (a user, a team, a bot); `HasLikes` on the model that is liked. A model may use both: `givenLikes()` holds the likes it gave, `likes()` the likes it received.
- `like()` and `unlike()` return whether this call changed the table, not the current state; `toggleLike()` returns the new state. Use `hasLiked()` for the current state. For a like button, send the state the user wants and call `like()` or `unlike()`, not `toggleLike()`.
- The writes need saved models and throw `InvalidArgumentException` for an unsaved one; `hasLiked()` and `likedBy()` return false.
- Count and filter in SQL: `withCount('likes')`, `whereLikedBy($user)`, `likes()->count()`. Never `$post->likes->count()`, which loads every like.
- `LikeCreated` and `LikeRemoved` are dispatched after the outermost transaction commits and dropped on rollback. Turn them off with `pharaonic.likes.events` or `Like::withoutLikeEvents(fn () => ...)`.
- The package has no routes, controllers or views and never reads the authenticated user: authorize the request first, then call the trait methods.

### Main features

@verbatim
<code-snippet name="Add the traits and like" lang="php">
use Pharaonic\Laravel\Likes\Concerns\CanLike;
use Pharaonic\Laravel\Likes\Concerns\HasLikes;

class User extends Authenticatable { use CanLike; }
class Post extends Model { use HasLikes; }

$user->like($post);        // true: created; false: it already existed
$user->unlike($post);      // true: removed; false: there was none
$user->toggleLike($post);  // the new state
$user->hasLiked($post);    // bool
$post->likedBy($user);     // the same check from the liked model
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Count and filter in SQL" lang="php">
use Pharaonic\Laravel\Likes\Models\Like;

$posts = Post::withCount([
    'likes',
    'likes as liked_by_me' => fn ($query) => $query->whereLiker($request->user()),
])->latest()->paginate();

Post::whereLikedBy($user)->get();
Like::whereLikeable($post)->count();
</code-snippet>
@endverbatim

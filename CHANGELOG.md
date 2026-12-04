# Changelog

All notable changes to this project are documented here.

## 13.2.0 - Unreleased

### Added

- Supports PHP 8.6.
- Laravel Boost resources: a `resources/boost/guidelines/core.blade.php` guideline and a `likes-development` skill, installed into your coding agent by `php artisan boost:install`. The docs have an AI Ready section.

### Changed

- A deadlock or MariaDB's error 1020 outside a transaction now runs the insert or delete again up to five runs in all, one budget shared by every reason to run again, after a short jittered pause that grows with each run. It was three runs without a pause, and error 1020 was not retried. Inside a transaction these errors still reach the caller.

### Fixed

- In an application's tests that use `RefreshDatabase`, `LikeCreated` and `LikeRemoved` waited for the transaction it opens around each test, which never commits, so `Event::fake()` never saw them. That transaction no longer counts: the events are dispatched as if it were not there.

## 13.1.0 - 2026-12-04

### Added

- `pharaonic.likes.events` setting (default `true`) and `Like::withoutLikeEvents()` to dispatch `LikeCreated` and `LikeRemoved` never, or not for one callback. Scopes nest, restore the previous state when the callback throws, and a change made inside one stays silent when its transaction commits later.
- English and Arabic translations of the package's exception messages, under the `likes` namespace, published with the `likes-translations` and `pharaonic-translations` tags (and `laravel-likes`, `pharaonic`).

### Changed

- `LikeCreated` and `LikeRemoved` are dispatched once the outermost database transaction commits, and dropped when it rolls back. Outside a transaction they are still dispatched right after the write.
- The package's exception messages follow the application's locale. The English text is unchanged.
- `illuminate/config`, `illuminate/container`, `illuminate/events` and `illuminate/translation` are required explicitly; they were already used through the framework.

### Fixed

- Inside a transaction on MariaDB 11.6 and later, `like()` and `likeBy()` threw error 1020 (`Record has changed since last read`), and MariaDB rolled the transaction back, when another request had committed the same like after the transaction's first read. They now return false without a locking read. `toggleLike()` still needs the row and leaves that error to the caller, as with a deadlock.

### Compatibility

- Behavior changes from 13.0.x: listeners of `LikeCreated` and `LikeRemoved` no longer run inside the caller's transaction, and never for a rolled-back change. See the upgrade guide.
- MariaDB 11 is tested in CI alongside SQLite, MySQL 8.4 and PostgreSQL 16.

## 13.0.3 - 2026-11-13

### Fixed

- Inside a database transaction, `like()`, `likeBy()` and `toggleLike()` threw the unique index violation when another request had committed the same like after the transaction's first read (MySQL's REPEATABLE READ). They now find that like with a locking read and return false, as they do outside a transaction.

## 13.0.2 - 2026-11-04

### Changed

- The error for an existing likes table no longer points to an upgrade guide: it says to set `pharaonic.likes.table` to another name, or move the existing table out of the way.

## 13.0.1 - 2026-11-04

### Removed

- The "Upgrading from Laravel Users" section of the documentation, with the links and FAQ entry that pointed to it.

## 13.0.0 - 2026-11-04

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4 or 8.5. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.

## 12.0.0 - 2026-11-04

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12 on PHP 8.2, 8.3, 8.4 or 8.5.
- The same API and behavior as 11.0.0.

## 11.0.0 - 2026-11-04

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11 on PHP 8.2, 8.3 or 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0. The relations and scopes declare their generic types (`MorphMany<Like, $this>`, `MorphTo<Model, $this>`) for static analysis.

## 10.0.0 - 2026-11-04

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10 on PHP 8.1, 8.2 or 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

## 9.0.0 - 2026-11-04

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9.33+ on PHP 8.0, 8.1 or 8.2. Laravel 9.33 is the first 9.x release that requires a Carbon release (2.62.1+) working on PHP 8.2; with older ones, every date method throws a `TypeError` on PHP 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - 2026-11-04

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 or 8.1.
- The same API and behavior as 7.0.0. With `Relation::enforceMorphMap()`, liking with an unmapped model throws Laravel's `ClassMorphViolationException` before anything is written.

## 7.0.0 - 2026-11-04

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - 2026-11-04

### Added

- `CanLike` for the model that likes: `like()`, `unlike()`, `hasLiked()`, `toggleLike()`, and the `givenLikes()` relation.
- `HasLikes` for the model that is liked: `likeBy()`, `unlikeBy()`, `likedBy()`, the `likes()` relation, and the `whereLikedBy()` scope. A model can use both traits.
- The `Like` model with `liker()` and `likeable()` relations and `whereLiker()` and `whereLikeable()` scopes.
- A `likes` table whose unique index keeps each liker and likeable pair to one row, with string ids so integer, UUID, and ULID keys share it.
- `LikeCreated` and `LikeRemoved` events, dispatched only when a call inserts or deletes a like.
- Likes are deleted with the model that gave or received them, and kept when it is only soft deleted.
- `pharaonic.likes.table` and `pharaonic.likes.cleanup_on_delete` settings.

### Compatibility

- Laravel 6 on PHP 8.0.
- Replaces the likes of `pharaonic/laravel-users`, whose methods return different values and whose table needs converting first (the guide this release linked was removed in 6.0.1).

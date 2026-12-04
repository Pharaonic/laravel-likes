## Upgrade Guide

### From 12.0.x to 12.1

Run `composer update pharaonic/laravel-likes`. No migration and no code change is needed. Read the changes below.

#### Events wait for the transaction

`LikeCreated` and `LikeRemoved` used to be dispatched right after the insert or delete, even inside a transaction that rolled back later. They are now dispatched once the outermost transaction commits, and dropped when it rolls back. Outside a transaction nothing changes.

A listener that relied on running inside your transaction, for example to write more rows that roll back with it, now runs after the commit. Do that work in the transaction itself instead. See [Events](#events).

#### Events can be turned off

The new `events` setting (default `true`) and `Like::withoutLikeEvents()` turn the events off globally or for one callback. If you published `config/pharaonic/likes.php`, add `'events' => true,` to keep the file complete. A missing key counts as `true`.

#### Translated messages

The messages of the package's exceptions are now translated into the application's locale, in English and Arabic. The English text is unchanged. Publish them with `php artisan vendor:publish --tag=likes-translations` to change them.

#### MariaDB

Inside a transaction on MariaDB 11.6 or later, `like()` and `likeBy()` threw error 1020 (`Record has changed since last read`) when another request had committed the same like after the transaction's first read. They now return false. `toggleLike()` still has to delete that like, so it can still raise that error, and MariaDB has then rolled the transaction back: run the transaction again. See [Integrity and Concurrency](#integrity-and-concurrency).

### From `pharaonic/laravel-users`

Laravel Likes is a separate package with its own `likes` table and its own return values. It does not convert the table of `pharaonic/laravel-users`. See [Troubleshooting](#troubleshooting) when a `likes` table already exists.

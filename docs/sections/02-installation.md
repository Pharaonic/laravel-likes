## Installation

Install the package with Composer and create its table.

### Requirements

- PHP 8.0, 8.1 or 8.2
- Laravel 9.33 or later
- MySQL, MariaDB, PostgreSQL or SQLite

### Composer Installation

```bash title="Terminal" no-line-numbers
composer require pharaonic/laravel-likes
```

The service provider is registered automatically.

### Run Migrations

The package loads its migration automatically, so the `likes` table is created with your other migrations:

```bash title="Terminal" no-line-numbers
php artisan migrate
```

To change the migration before it runs, publish it into `database/migrations`:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=likes-migrations
```

The published file keeps the package's file name, `2026_11_04_000001_create_pharaonic_likes_table.php`, so Laravel runs your copy instead of the package's, never both.

:::warning Existing likes table
The migration stops with an error when a `likes` table already exists, for example one created by `pharaonic/laravel-users`. Set `pharaonic.likes.table` to another name before migrating, or move that table out of the way first.
:::

### Publish Configuration

Publish the configuration only when you need another table name or want to turn off the events or the cleanup on delete:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=likes-config
```

The file is published to `config/pharaonic/likes.php`.

### Publish Translations

The package's messages come in English and Arabic and follow the application's locale. Publish them only to change their wording or add a language:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=likes-translations
```

The files are published to `lang/vendor/likes` (the application's `lang_path()`), where your copies override the package's, key by key.

:::success Installation Complete
You're all set! Add `CanLike` and `HasLikes` to your models, as [Basic Usage](#basic-usage) shows.
:::

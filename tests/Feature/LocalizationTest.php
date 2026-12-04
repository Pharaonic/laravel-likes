<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;

/**
 * The message of the InvalidArgumentException the callback throws.
 */
function likesMessageOf(callable $callback): string
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return $exception->getMessage();
    }

    throw new RuntimeException('No exception was thrown.');
}

/**
 * @param  array<string, mixed>  $messages
 * @return array<int, string>
 */
function likesMessageKeys(array $messages, string $prefix = ''): array
{
    $keys = [];

    foreach ($messages as $key => $value) {
        $keys = array_merge($keys, is_array($value) ? likesMessageKeys($value, $prefix.$key.'.') : [$prefix.$key]);
    }

    sort($keys);

    return $keys;
}

test('english and arabic have the same keys', function () {
    $english = require __DIR__.'/../../resources/lang/en/messages.php';
    $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

    expect(likesMessageKeys($arabic))->toBe(likesMessageKeys($english));
});

test('messages follow the current locale', function () {
    $post = Post::create();

    expect(likesMessageOf(fn () => (new User)->like($post)))->toContain('is not saved');

    $this->app->setLocale('ar');
    expect(likesMessageOf(fn () => (new User)->like($post)))->toContain('غير محفوظ')->toContain(User::class);

    $this->app->setLocale('en');
    expect(likesMessageOf(fn () => (new User)->like($post)))->toContain('is not saved');
});

test('the application can override a message', function () {
    // Where the translator looks for application overrides of a namespace.
    $overrides = $this->app['path.lang'].'/vendor/likes';
    $directory = $overrides.'/en';
    File::ensureDirectoryExists($directory);
    File::put($directory.'/messages.php', "<?php\n\nreturn ['unsaved' => 'Save the :side first.'];\n");

    try {
        $this->app->make('translator')->setLoaded([]);

        expect(likesMessageOf(fn () => (new User)->like(Post::create())))->toBe('Save the liker first.');
    } finally {
        File::deleteDirectory($overrides);
    }
});

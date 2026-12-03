<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Likes\LikesServiceProvider;

test('the provider is registered', function () {
    $this->assertNotEmpty($this->app->getProviders(LikesServiceProvider::class));
});

test('the configuration defaults are merged', function () {
    $this->assertSame('likes', $this->app['config']->get('pharaonic.likes.table'));
    $this->assertTrue($this->app['config']->get('pharaonic.likes.events'));
    $this->assertTrue($this->app['config']->get('pharaonic.likes.cleanup_on_delete'));
});

test('the configuration is published to config pharaonic', function () {
    $source = likesNormalisedPath(realpath(__DIR__.'/../../config/likes.php'));

    foreach (['pharaonic', 'laravel-likes', 'pharaonic-config', 'likes-config'] as $tag) {
        $published = likesPublishedPaths($tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(likesNormalisedPath($this->app->configPath('pharaonic/likes.php')), $published[$source]);
    }
});

test('the migrations are published to database migrations', function () {
    $source = likesNormalisedPath(realpath(__DIR__.'/../../database/migrations'));

    foreach (['pharaonic', 'laravel-likes', 'pharaonic-migrations', 'likes-migrations'] as $tag) {
        $published = likesPublishedPaths($tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(likesNormalisedPath($this->app->databasePath('migrations')), $published[$source]);
    }
});

test('the translations are published to the application lang vendor folder', function () {
    $source = likesNormalisedPath(realpath(__DIR__.'/../../resources/lang'));

    foreach (['pharaonic', 'laravel-likes', 'pharaonic-translations', 'likes-translations'] as $tag) {
        $published = likesPublishedPaths($tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(likesNormalisedPath($this->app->resourcePath('lang/vendor/likes')), $published[$source]);
    }
});

/**
 * The paths a tag publishes, source => target, with "/" separators on every OS.
 *
 * @return array<string, string>
 */
function likesPublishedPaths(string $tag): array
{
    $published = [];

    foreach (ServiceProvider::pathsToPublish(LikesServiceProvider::class, $tag) as $from => $to) {
        $published[likesNormalisedPath(realpath($from) ?: $from)] = likesNormalisedPath($to);
    }

    return $published;
}

function likesNormalisedPath(string|false $path): string
{
    return str_replace('\\', '/', (string) $path);
}

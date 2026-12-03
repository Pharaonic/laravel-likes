<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Tests\Feature;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Pharaonic\Laravel\Likes\Tests\Fixtures\Post;
use Pharaonic\Laravel\Likes\Tests\Fixtures\User;
use Pharaonic\Laravel\Likes\Tests\TestCase;

class LocalizationTest extends TestCase
{
    public function test_english_and_arabic_have_the_same_keys(): void
    {
        $english = require __DIR__.'/../../resources/lang/en/messages.php';
        $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

        $this->assertSame($this->keys($english), $this->keys($arabic));
    }

    public function test_messages_follow_the_current_locale(): void
    {
        $post = Post::create();

        $this->assertStringContainsString('is not saved', $this->messageOf(fn () => (new User)->like($post)));

        $this->app->setLocale('ar');
        $this->assertStringContainsString('غير محفوظ', $this->messageOf(fn () => (new User)->like($post)));
        $this->assertStringContainsString(User::class, $this->messageOf(fn () => (new User)->like($post)));

        $this->app->setLocale('en');
        $this->assertStringContainsString('is not saved', $this->messageOf(fn () => (new User)->like($post)));
    }

    public function test_the_application_can_override_a_message(): void
    {
        $directory = $this->app->resourcePath('lang/vendor/likes/en');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/messages.php', "<?php\n\nreturn ['unsaved' => 'Save the :side first.'];\n");

        try {
            $this->app->make('translator')->setLoaded([]);

            $this->assertSame('Save the liker first.', $this->messageOf(fn () => (new User)->like(Post::create())));
        } finally {
            File::deleteDirectory($this->app->resourcePath('lang/vendor/likes'));
        }
    }

    private function messageOf(callable $callback): string
    {
        try {
            $callback();
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        $this->fail('No exception was thrown.');
    }

    /**
     * @param  array<string, mixed>  $messages
     * @return array<int, string>
     */
    private function keys(array $messages, string $prefix = ''): array
    {
        $keys = [];

        foreach ($messages as $key => $value) {
            $keys = array_merge($keys, is_array($value) ? $this->keys($value, $prefix.$key.'.') : [$prefix.$key]);
        }

        sort($keys);

        return $keys;
    }
}

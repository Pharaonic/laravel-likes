<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Likes\Models\Like;
use Pharaonic\Laravel\Likes\Support\LikeManager;

/**
 * One row per liker and likeable pair. The ids are strings, so integer,
 * UUID and ULID keys can share the table, and the unique index is what
 * keeps a pair from being liked twice, even under concurrent requests.
 */
class CreatePharaonicLikesTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $name = (new Like)->getTable();

        if (Schema::hasTable($name)) {
            throw new RuntimeException(LikeManager::message('table_exists', ['table' => $name]));
        }

        Schema::create($name, function (Blueprint $table) use ($name): void {
            $table->bigIncrements('id');
            $table->string('liker_type', 191);
            $table->string('liker_id', 64);
            $table->string('likeable_type', 191);
            $table->string('likeable_id', 64);
            $table->timestamps();

            // Also serves "likes of this model": its first two columns.
            $table->unique(['likeable_type', 'likeable_id', 'liker_type', 'liker_id'], $name.'_unique_pair');
            $table->index(['liker_type', 'liker_id'], $name.'_liker_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists((new Like)->getTable());
    }
}

<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Likes\Events;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Likes\Models\Like;

/**
 * Dispatched once for each like this package inserts through like(), likeBy()
 * or toggleLike(): right after the insert, or, inside a database transaction,
 * once the outermost transaction commits (never when it rolls back).
 */
final class LikeCreated
{
    public function __construct(
        public Like $like,
        public Model $liker,
        public Model $likeable,
    ) {
    }
}

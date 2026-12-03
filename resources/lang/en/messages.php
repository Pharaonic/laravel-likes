<?php

declare(strict_types=1);

return [

    'sides' => [
        'liker' => 'liker',
        'likeable' => 'likeable',
    ],

    'unsaved' => 'The :side [:model] is not saved: save it before it likes or is liked.',

    'no_key' => 'The :side [:model] has no usable primary key.',

    'key_too_long' => 'The key of the :side [:model] is :length characters long; the likes table stores keys of up to :max characters.',

    'type_too_long' => 'The morph type of the :side [:model] is :length characters long; the likes table stores types of up to :max characters. Register a shorter alias with Relation::morphMap().',

    'table_exists' => 'The [:table] table already exists, so pharaonic/laravel-likes cannot create it. Set pharaonic.likes.table to another name, or move the existing table out of the way.',

];

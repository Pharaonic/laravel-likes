<?php

declare(strict_types=1);

return [

    'sides' => [
        'liker' => 'المُعجِب',
        'likeable' => 'العنصر المُعجَب به',
    ],

    'unsaved' => ':side [:model] غير محفوظ: احفظه قبل أن يُعجِب أو يُعجَب به.',

    'no_key' => ':side [:model] ليس له مفتاح أساسي صالح.',

    'key_too_long' => 'مفتاح :side [:model] طوله :length حرفًا؛ جدول الإعجابات يخزّن مفاتيح حتى :max حرفًا.',

    'type_too_long' => 'نوع التعدد (morph type) لـ :side [:model] طوله :length حرفًا؛ جدول الإعجابات يخزّن أنواعًا حتى :max حرفًا. سجّل اسمًا مستعارًا أقصر باستخدام Relation::morphMap().',

    'table_exists' => 'الجدول [:table] موجود بالفعل، لذلك لا تستطيع pharaonic/laravel-likes إنشاءه. اضبط pharaonic.likes.table على اسم آخر، أو انقل الجدول الموجود.',

];

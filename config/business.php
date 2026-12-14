<?php

declare(strict_types=1);

return [
    // DB の日時の保存形式は変えず、営業日・日計・月計の区切りだけをこのタイムゾーンで判定する。
    'timezone' => 'Asia/Tokyo',
    'sales_target_default_key' => 'sales.target.default_amount',
];

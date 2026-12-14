<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| 開発用の固定管理者アカウント
|--------------------------------------------------------------------------
| DB を作り直してもシーダーで同じ開発管理者を復元できるようにする。
| local、development、testing のみで作成する。本番ではシーダーを単独で実行しても作成しない。
| 開発用の認証情報の既定値はこのファイルだけに置く。
*/

return [

    // このリストに含まれる環境でのみ開発管理者を作成する。
    'environments' => ['local', 'development', 'testing'],

    'name' => env('DEV_ADMIN_NAME', '開発管理者'),
    'email' => env('DEV_ADMIN_EMAIL', 'dev-admin@app.test'),
    'password' => env('DEV_ADMIN_PASSWORD', 'password'),
];

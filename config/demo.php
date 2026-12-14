<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| 手元で試すときの自動入力
|--------------------------------------------------------------------------
| ログインなどの画面に、開発用アカウントのメールアドレスとパスワードを最初から入れる。
| APP_ENV=local のときだけ働く。DEMO_AUTOFILL=false で止められる。
*/

return [

    'autofill' => (bool) env('DEMO_AUTOFILL', true),

    // DemoScenarioSeeder が作る顧客の一人
    'customer' => [
        'email' => 'cust01@demo.example',
        'password' => 'password',
    ],
];

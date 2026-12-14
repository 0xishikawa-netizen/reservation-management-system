<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | 既定のディスク
    |--------------------------------------------------------------------------
    |
    | ファイル操作時にディスクを指定しなければこの保存先を使う。
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | ディスクの設定
    |--------------------------------------------------------------------------
    |
    | 同じドライバーを使うディスクも用途ごとに複数定義できる。
    |
    | 対応ドライバーは local、ftp、sftp、s3。
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        'backups' => [
            'driver' => env('BACKUP_DISK_DRIVER') ?: 'local',
            'root' => env('BACKUP_DISK_ROOT') ?: storage_path('backups'),
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | シンボリックリンク
    |--------------------------------------------------------------------------
    |
    | storage:link が作成するリンクのパスをキーに、リンク先のパスを値に指定する。
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];

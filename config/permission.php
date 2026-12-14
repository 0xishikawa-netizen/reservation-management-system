<?php

use Spatie\Permission\DefaultTeamResolver;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return [

    'models' => [

        /*
         * HasPermissions が権限の取得に使う Eloquent モデル。
         *
         * Spatie\Permission\Contracts\Permission を実装する必要がある。
         */

        'permission' => Permission::class,

        /*
         * HasRoles がロールの取得に使う Eloquent モデル。
         *
         * Spatie\Permission\Contracts\Role を実装する必要がある。
         */

        'role' => Role::class,

    ],

    'table_names' => [

        /*
         * ロールの保存先。
         */

        'roles' => 'roles',

        /*
         * 権限の保存先。
         */

        'permissions' => 'permissions',

        /*
         * モデルに直接付与した権限を記録する中間テーブル。
         */

        'model_has_permissions' => 'model_has_permissions',

        /*
         * モデルに付与したロールを記録する中間テーブル。
         */

        'model_has_roles' => 'model_has_roles',

        /*
         * 各ロールに含まれる権限を記録する中間テーブル。
         */

        'role_has_permissions' => 'role_has_permissions',
    ],

    'column_names' => [
        /*
         * 中間テーブルの外部キー名を変更する場合に指定する。
         */
        'role_pivot_key' => null, // 既定値は role_id
        'permission_pivot_key' => null, // 既定値は permission_id

        /*
         * 関連モデルの主キーを指す列名。主キーが UUID なら model_uuid などに変更できる。
         */

        'model_morph_key' => 'model_id',

        /*
         * チーム機能で使う外部キーの列名。
         */

        'team_foreign_key' => 'team_id',
    ],

    /*
     * 権限の検査を Gate に登録する。独自の判定を使う場合は無効にする。
     */

    'register_permission_check_method' => true,

    /*
     * Octane で処理が終了するたびに権限情報を更新する。
     * 通常は不要だが、Octane と Vapor を併用する場合などに利用できる。
     */
    'register_octane_reset_listener' => false,

    /*
     * ロールや権限の付与・解除を通知する。次のイベントにリスナーを登録して使う。
     * \Spatie\Permission\Events\RoleAttached
     * \Spatie\Permission\Events\RoleDetached
     * \Spatie\Permission\Events\PermissionAttached
     * \Spatie\Permission\Events\PermissionDetached
     *
     */
    'events_enabled' => false,

    /*
     * チーム機能を使う場合は、マイグレーションの実行前に有効にしておく。
     * 実行済みの場合は、新しいマイグレーションで roles、model_has_roles、
     * model_has_permissions に team_foreign_key で指定した列を追加する。
     */

    'teams' => false,

    /*
     * 権限の判定に使うチーム ID を取得するクラス。
     */
    'team_resolver' => DefaultTeamResolver::class,

    /*
     * クライアントクレデンシャル認証で Passport のクライアントの権限を検査する。
     */

    'use_passport_client_credentials' => false,

    /*
     * 必要な権限名が例外メッセージから漏れるのを防ぐため、既定では表示しない。
     */

    'display_permission_in_exception' => false,

    /*
     * 必要なロール名が例外メッセージから漏れるのを防ぐため、既定では表示しない。
     */

    'display_role_in_exception' => false,

    /*
     * 権限名のワイルドカード検索は既定で無効。
     */

    'enable_wildcard_permission' => false,

    /*
     * ワイルドカードの区切り文字を変更する場合は、独自の解釈クラスを指定する。
     */
    // 'wildcard_permission' => Spatie\Permission\WildcardPermission::class,

    /* 権限のキャッシュ */

    'cache' => [

        /*
         * 判定を高速化するため、既定ではすべての権限を 24 時間キャッシュする。
         * 権限やロールを更新するとキャッシュは自動的に消去される。
         */

        'expiration_time' => DateInterval::createFromDateString('24 hours'),

        /*
         * 全権限をまとめて保存するキャッシュキー。
         */

        'key' => 'spatie.permission.cache',

        /*
         * config/cache.php のストア名を指定する。default なら既定のストアを使う。
         */

        'store' => 'default',
    ],
];

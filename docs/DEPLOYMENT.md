# デプロイの準備とロールバック

このリポジトリは公開用のサンプルで、本番運用はしていません。以下は本番に置く場合の手順の案で、実際の環境では未検証です。

## 前提

- PHP 8.3、MySQL 8.4、Node.js 22(ビルド時のみ)
- HTTPS で公開できるサーバー
- cron(スケジューラ)と、常駐するキューワーカー。リアルタイム通知を使う場合は Reverb も常駐させる

## 本番の設定

`.env.example` をもとに作り、次を必ず変えます。

| 項目 | 値 |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY`、`PII_LOOKUP_KEY` | 環境ごとに一意の値。失うと暗号化した値を読めず、検索もできなくなる |
| `SESSION_SECURE_COOKIE` / `SESSION_ENCRYPT` | `true` / `true` |
| `BACKUP_ARCHIVE_PASSWORD` | 必須。未設定だと本番の `backup:run` は失敗する |
| 保存時暗号化 | DB とバックアップの保存先で有効にする |
| `DB_PASSWORD` | サンプルの値を使わない |
| `MAIL_*`、`ADMIN_ALERT_EMAIL` | 実際の送信先 |
| `STRIPE_*` | テストキーのみ。このリポジトリは本番キーを起動時に拒否する |

## 手順

1. データベースをバックアップし、復元できることを確認する(`php artisan backup:run` の後に `php artisan app:backup:verify-restore`)
2. `php artisan down`
3. 対象のコミットを取得し、`composer install --no-dev --optimize-autoloader`、`npm ci && npm run build`
4. `php artisan migrate --force`
5. `php artisan optimize`、キューワーカーと Reverb を再起動
6. `php artisan up`
7. ログイン、予約の作成と取消、管理画面の表示、`storage/logs` を確認する

cron には次を登録します。

```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

## ロールバック

1. `php artisan down`
2. 直前のコミットに戻し、手順 3 と 5 をやり直す
3. マイグレーションを含むリリースは、`migrate:rollback` ではなくバックアップからの復元を基本にする。列やデータを消すマイグレーションは戻せないため
4. 復元した場合は、バックアップ後に発生した予約と決済を Stripe の記録と突き合わせる(`php artisan payments:reconcile`)
5. `php artisan up`

## 公開前に決めること

- [個人情報の保護設計](SECURITY_DESIGN.md) の前提(保存時暗号化、DB の公開範囲、閲覧権限)を満たせるか
- 顧客データの保持期間
- 外部予約サービスとの連携は未実装です

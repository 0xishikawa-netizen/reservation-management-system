# 開発エージェント共通ガイド

Claude Code と Codex の両方が読む入口です。

## プロジェクト

- 予約・顧客管理システム。Laravel 13 / PHP 8.3 / Vue 3 + TypeScript / Inertia.js / Vuetify / MySQL 8
- 決済は Stripe(テストモードのみ)。外部予約サービスとの連携は設計段階で、模擬実装だけがある
- サンプルの店舗名・氏名・数値はすべて架空

## 作業前に読む規約

正本は `.claude/rules/` です。Claude Code は自動で読み込みます。Codex は該当するものを自分で読んでください。

| ファイル      | 読むとき                             |
| ------------- | ------------------------------------ |
| `general.md`  | 常に                                 |
| `backend.md`  | `app/` `database/` `routes/` を扱う  |
| `frontend.md` | `resources/js/` を扱う               |
| `testing.md`  | テストを書く・実行する               |
| `security.md` | 認証、決済、個人情報、外部入力を扱う |

## コマンド

PHP と Composer はローカルに不要です。Docker(Laravel Sail)を使います。

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan test      # バックエンドのテスト
./vendor/bin/sail bin pint --test   # PHP の整形確認
npm run test                        # フロントエンドのテスト
npm run build                       # 型チェックとビルド
npm run check:safety                # 公開してはいけない情報の検査
npm run test:tooling                # フックのテスト
```

## 禁止事項

- 指示がないリモートへの送信、デプロイ、Git 履歴の書き換え
- Stripe の本番キーの使用、本番の外部サービスへの接続
- 実在する人物・店舗の情報を、コード・テスト・資料に書くこと
- サンドボックスや承認の回避

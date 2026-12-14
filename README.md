# 予約・顧客管理システム

ポートフォリオサイト: <https://ti-engineer.vercel.app>

整体院やサロンのような、担当者と施術ブースを持つ店舗向けの予約・顧客管理 Web アプリケーションです。個人開発で、設計・実装・テストまで行っています。

> 開発中のシステムで、商用運用はしていません。店舗名・氏名・数値はすべて架空です。決済は Stripe のテストモードを前提にしています。

## 画面

架空のデータを入れた開発環境で撮影しています。

| Web 予約 | 予約ボード(管理) |
| --- | --- |
| ![Web 予約でメニューを選ぶ画面](docs/images/booking.png) | ![担当者ごとの時間帯に予約を並べた予約ボード](docs/images/board.png) |

![顧客一覧の画面](docs/images/customers.png)

## 開発の背景と課題

予約台帳、顧客情報、回数券や会員プラン、会計、日報が別々に管理されていると、同じ内容の転記と確認が発生します。予約を起点にこれらをつなぎ、次の課題を解くことを目的にしています。

- 担当者・ブースの二重予約を防ぐ
- 来店から会計、売上集計、帳票出力までを一続きにする
- 個人情報を守りながら、必要な人だけが扱えるようにする

## 実装状況

| 状態                     | 内容                                                                                                                                 |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| 実装済み(開発環境)       | 予約台帳、Web 予約、予約の変更・取消、顧客管理、カルテ、スタッフ・シフト、ブース、回数券、会員プラン、会計、日報・月報、Excel 出力 |
| 実装済み(模擬の決済で検証) | 事前決済・返金・定期課金、Webhook。Stripe のテスト環境との結合確認はこれから                                                      |
| 模擬実装のみ(設計段階)   | 外部の予約サービスとの同期(実際の接続はしていません)                                                                                 |
| 今後                     | 本番環境の構築と運用                                                                                                                 |

## 技術と選定理由

| 分類           | 技術                        | 選んだ理由                                                             |
| -------------- | --------------------------- | ---------------------------------------------------------------------- |
| バックエンド   | PHP 8.3 / Laravel 13        | 認証、キュー、スケジューラ、課金(Cashier)まで標準的な形でそろう        |
| フロントエンド | Vue 3 / TypeScript / Vite   | 予約台帳のような操作の多い画面を、型付きの部品に分けて作れる           |
| 画面連携       | Inertia.js                  | API を別に設計せず、サーバー側の認可とルーティングをそのまま使える     |
| UI             | Vuetify                     | フォームや表などの業務画面の部品がそろっている                         |
| DB             | MySQL 8.4                   | 一意制約と行ロックで予約の整合性を守れる                               |
| 通知           | Laravel Reverb              | 追加の外部サービスなしで、新着予約を管理画面へ配信できる               |
| テスト         | PHPUnit / Vitest            | 業務ロジックと画面部品をそれぞれ検証する                               |
| 開発環境       | Docker(Laravel Sail)        | PHP と MySQL をローカルに入れずに同じ環境を作れる                      |

## 構成

```mermaid
flowchart LR
  customer[顧客の画面] --> app
  staff[管理画面] --> app
  app[Laravel + Inertia / Vue] --> db[(MySQL)]
  app --> stripe[Stripe テストモード]
  stripe -- Webhook --> app
  app -- Reverb --> staff
  app --> mail[メール: 開発時は Mailpit]
  app -.模擬実装.-> external[外部予約サービス]
```

### アーキテクチャ

```mermaid
flowchart LR
  http[Http: Controller / FormRequest / Middleware] --> actions[Actions: 1 操作]
  http --> domain[Domain: 業務ロジック]
  http --> queries[Queries: 読み取り]
  actions --> domain
  domain --> models[Models]
  queries --> models
```

### ディレクトリ

```text
app/
  Actions/        画面の 1 操作に対応する処理
  Domain/         予約、決済、会計、回数券、会員、帳票などの業務ロジック
  Http/           Controller、FormRequest、Middleware
  Queries/        一覧や台帳の読み取り
  Models/         Eloquent モデル
database/         マイグレーション、シーダー(架空のデータ)
resources/js/     Pages、components、composables
tests/            PHPUnit(Feature / Unit)、開発用フックのテスト
```

## DB 設計(予約と決済の中心部分)

```mermaid
erDiagram
  customers ||--o{ reservations : "予約する"
  services ||--o{ reservations : "メニュー"
  reservations ||--o{ reservation_resource_slots : "枠を確保する"
  reservations ||--o{ payments : "支払う"
  payments ||--o{ payment_refunds : "返金する"
  reservations ||--o| visits : "来店"
  visits ||--o| checkouts : "会計"
  customers ||--o{ ticket_wallets : "回数券"
  customers ||--o{ memberships : "会員プラン"
```

## 予約管理

- メニュー、担当者、ブース、シフト、予定ブロックから空き枠を計算します
- 状態(仮押さえ、確定、完了、取消、無断キャンセルなど)は状態遷移の定義を通して変更します
- 仮押さえは期限切れになると定期処理で解放します

### 排他制御

二重予約は、次の 3 つを組み合わせて防ぎます。

1. 担当者・ブースごとの時間枠を `reservation_resource_slots` に登録し、`(resource_type, resource_id, slot_start)` の一意制約で重複を拒否する
2. 予約と予定ブロックの書き込みは、トランザクション内で担当者 → ブースの順に行ロックを取る(順序を固定してデッドロックを避ける)
3. 予約の変更は `version` 列を確認し、他の人が先に更新していた場合は拒否する

## 顧客管理

電話番号、生年月日、顧客情報の自由記述(顧客メモなど)は暗号化して保存し、電話番号の検索には鍵付きハッシュの列を使います。氏名・カナ・メールアドレスは、部分一致検索やログインに使うため、アプリケーションでは暗号化していません(判断の理由は [個人情報の保護設計](docs/SECURITY_DESIGN.md))。顧客一覧、来店履歴、カルテ、回数券・会員の残高を管理します。

## 決済

- Stripe の呼び出しはゲートウェイの境界を通し、テストでは模擬実装に差し替えます
- 操作ごとの冪等キーで二重請求を防ぎます
- Webhook は署名を検証し、`event.id` の一意制約で再送を無害化します。失敗した場合は 500 を返して再送させます
- 取りこぼしは照合処理(`payments:reconcile` など)で確認します

## 認証・認可

- Laravel Fortify(登録、メール確認、パスワード再設定)と Google ログイン
- スタッフ・管理者には認証アプリ(TOTP)による 2 要素認証を必須にする
- ロール(customer / staff / manager / admin)と権限、Policy で操作を制限する

## リアルタイム通知

Web 予約が入ると、台帳の閲覧権限を持つ管理者だけが購読できるチャンネルへ通知します(Laravel Reverb)。初期設定では配信せず、使う場合は `BROADCAST_CONNECTION=reverb` と Reverb の設定が必要です。

## 環境構築

必要なものは Docker と Node.js 22 です。

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD:/var/www/html" -w /var/www/html laravelsail/php83-composer:latest composer install --ignore-platform-reqs
```

```bash
cp .env.example .env
```

```bash
./vendor/bin/sail up -d
```

```bash
./vendor/bin/sail artisan key:generate
```

`.env` の `PII_LOOKUP_KEY` に、検索用ハッシュの鍵を設定します。

```bash
openssl rand -base64 32
```

```bash
./vendor/bin/sail artisan migrate --seed
```

```bash
npm install && npm run dev
```

架空の予約データも入れる場合(`APP_ENV=local` 専用。予約と顧客のデモデータは作り直します):

```bash
./vendor/bin/sail artisan db:seed --class=DemoScenarioSeeder
```

ブラウザで <http://localhost> を開きます。開発用の管理者は `.env` の `DEV_ADMIN_*` で作られ(本番環境では作られません)、初回ログイン時に認証アプリ(TOTP)の登録を求められます。決済を画面で試す場合は、自分の Stripe テストキーを `.env` に設定します。

`APP_ENV=local` のときは、ログインや新規登録の画面に開発用のメールアドレスとパスワードが自動で入ります。止める場合は `.env` に `DEMO_AUTOFILL=false` を設定します。

AI エージェントからのリモートへの送信は、Git 側の `.githooks/` で止めます。開発に使う場合は、clone した後に一度、次を実行します。

```bash
git config core.hooksPath .githooks
```

## テストと品質確認

```bash
./vendor/bin/sail artisan test
```

```bash
./vendor/bin/sail bin pint --test
```

```bash
npm run test
```

```bash
npm run build
```

```bash
npm run check:safety
```

## セキュリティ

- 秘密情報は環境変数で管理し、リポジトリには含めません
- 電話番号・生年月日・顧客情報の自由記述の暗号化、監査ログ、ログイン試行の制限、セキュリティヘッダー、顧客の匿名化コマンドを実装しています。脅威モデルは [個人情報の保護設計](docs/SECURITY_DESIGN.md) にあります
- サンプルデータは架空です。実在の店舗や人物の情報は含みません

本番に置く場合の手順の案は [デプロイの準備とロールバック](docs/DEPLOYMENT.md) にあります。

## ライセンス

閲覧と手元での動作確認は自由です。再配布・改変公開・商用利用はできません([LICENSE](LICENSE))。

## AI 駆動開発の基盤

Claude Code を設計と統合、OpenAI Codex を範囲を区切った実装とレビューに使います。

| ファイル                                  | 役割                             | 読み込まれるとき                 |
| ----------------------------------------- | -------------------------------- | -------------------------------- |
| `AGENTS.md` / `CLAUDE.md`                 | 両エージェント共通の入口と分担   | 作業の開始時                     |
| `.claude/rules/`                          | 領域ごとの規約(正本)             | 該当する領域を扱うとき           |
| `.claude/skills/`                         | 品質確認や委譲の手順             | 手順が必要なとき                 |
| `.claude/agents/`                         | 読み取り専用のレビュー担当       | レビューを依頼するとき           |
| `.claude/settings.json`                   | 読み取り禁止とフック             | Claude Code の起動時             |
| `scripts/dev/hooks/guard.mjs`             | 危険な操作を実行前に止める       | コマンド実行・ファイル編集の直前 |
| `.codex/delegation.json`、`scripts/codex/` | Codex のモデル・権限の固定と記録 | Codex へ委譲するとき             |

規約を変えるときは `.claude/rules/` だけを直し、他の場所には複製しません。フックを変えたら `npm run test:tooling` を実行します。

## 今後の改善

- 外部予約サービスとの実際の連携
- 扱う情報が増える場合の、暗号化の範囲の見直し
- 本番環境の構成、監視、バックアップ復元の訓練
- ブラウザでの画面操作の自動テスト

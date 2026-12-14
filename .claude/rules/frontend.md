# Rule: フロントエンド(Vue / TypeScript)

- `<script setup lang="ts">` を使い、Props と Emits に型を付ける。`any` と安易な `as` を使わない
- 画面は `Pages/`、機能ごとの部品は `components/<機能>/`、機能を知らない部品は `components/common/`
- 状態や操作のまとまりは `composables/` に切り出す。算出できる値は状態にしない
- 表示文言は `constants/messages*` にまとめる
- 色と余白はデザイントークン(`design/`)と `--app-*` 変数を使う
- 入力欄にはラベルを付け、キーボードで操作できるようにする

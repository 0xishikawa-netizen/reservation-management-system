---
name: codex-delegation
description: Codex に調査・実装・レビューを委譲するときの手順。タスク指示書の作成、実行、結果の検証まで行う。軽微な修正や会話だけの依頼では使わない。
---

# Codex への委譲

1. `task-template.md` を写して `reports/codex/tasks/<名前>.md` を作る。個人情報や秘密情報を書かない
2. 実装(`implement` `test` `refactor`)は専用の worktree で行う: `git worktree add ../codex-<名前> -b codex/<名前>`
3. 実行: `node scripts/codex/run.mjs <mode> <指示書> [--cd <worktree>]`
4. `reports/codex/<タスクID>/meta.json` でモデル、推論レベル、状態を確認する
5. 差分を読み、品質ゲートを実行してから取り込む。指摘の採否と理由を記録する

指定モデルが使えない場合は、別のモデルに切り替えず原因を報告する。

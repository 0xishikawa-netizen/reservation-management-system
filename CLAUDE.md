# CLAUDE.md

@AGENTS.md

以下は Claude Code だけに適用します。

## 役割と委譲

Claude Code は設計、タスク分割、成果の統合、最終確認を担当します。

| 作業                                   | 担当                                        |
| -------------------------------------- | ------------------------------------------- |
| 1〜2ファイルの軽い修正                 | 自分で行う                                  |
| 担当ファイルを区切れる実装、広い調査   | Codex(`codex-delegation` スキル)            |
| 重要な変更のレビュー                   | 実装者と別の担当(`code-reviewer` / Codex)   |
| 認証・権限・決済・個人情報に関わる変更 | `security-reviewer`(必要なら Codex も)      |

Codex のモデルと推論レベルは `.codex/delegation.json` だけで管理します。

/**
 * PreToolUse フック。取り消しが難しい操作と、手で編集してはいけないファイルへの変更を止める。
 * 終了コード 2 でツール実行を拒否し、理由を標準エラーでエージェントへ返す。
 * 権限設定の代わりではなく、うっかりミスを防ぐための追加の網。
 * コマンドの文字列を見るだけなので、スクリプトの中の操作は検出できない。
 * リモートへの送信は、Git 側の .githooks/pre-push でも止める。
 * 文書の本文に対象の語が含まれるコマンドも止まる。文書はファイル編集で書く。
 */
import { readFileSync } from 'node:fs'

const input = JSON.parse(readFileSync(0, 'utf8') || '{}')
const { tool_name: tool, tool_input: args = {} } = input

const deny = (reason) => {
  console.error(reason)
  process.exit(2)
}

if (tool === 'Bash') {
  const command = String(args.command ?? '')
  // git と副コマンドの間に -C <フォルダ> や -c <設定> が入っても検出する。
  const git = String.raw`\bgit\b(?:\s+-[Cc]\s+(?:"[^"]*"|'[^']*'|\S+)|\s+-\S+)*\s+`
  const forbidden = [
    [new RegExp(git + String.raw`push\b`), 'リモートへの push は本人の明示的な指示が必要です'],
    [/\bvercel\b.*--prod\b/, '本番デプロイは本人の明示的な指示が必要です'],
    [
      new RegExp(git + String.raw`(reset\s+--hard|filter-branch)\b`),
      '変更や履歴を失う操作は実行しません',
    ],
    // -f は -fd や -xdf のように他の指定とまとめて書ける。確認だけの -n は対象外。
    [
      new RegExp(git + String.raw`clean\b[^;&|]*\s(--force\b|-[a-zA-Z]*f)`),
      '未追跡ファイルを失う操作は実行しません',
    ],
    // Git 側のフックを外す操作は止める。
    [/(-u\s*|unset\s[^;&|]*)CLAUDECODE|CLAUDECODE=/, 'Git のフックを無効にする操作は実行しません'],
    [
      /(-c\s+core\.hookspath|config\s+(?!--get)[^;&|]*core\.hookspath)/i,
      'Git のフックの場所は変更しません',
    ],
    [/--dangerously-bypass|danger-full-access|--yolo\b/, 'サンドボックスや承認の回避は禁止です'],
  ]
  for (const [re, reason] of forbidden) if (re.test(command)) deny(reason)
} else {
  const file = String(args.file_path ?? '')
  if (/(^|\/)\.env(\.(?!example$)[\w.]+)?$/.test(file)) deny('.env は秘密情報のため編集しません')
  if (/(^|\/)(node_modules|vendor|public\/build)\//.test(file)) deny('生成物・依存ライブラリは編集しません')
}

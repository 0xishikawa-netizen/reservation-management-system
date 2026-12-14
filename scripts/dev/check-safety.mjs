/**
 * 公開してはいけない情報が、追跡対象のファイルに混入していないかを調べる。
 *
 * 一般的な形（鍵・電話番号・郵便番号・メール）はこのファイルで定義する。
 * 社名や顧客名は、このファイルに書くとそれ自体が漏えいになるため、
 * Git 管理外の `private/denylist.txt`（1行1語）から読み込む。
 *
 * 使い方: node scripts/dev/check-safety.mjs [ファイル...]（省略時は全追跡ファイル）
 * 終了コード: 問題なし 0 / 検出あり 1
 */
import { execFileSync } from 'node:child_process'
import { existsSync, readFileSync, statSync } from 'node:fs'
import { resolve, relative } from 'node:path'

const root = resolve(import.meta.dirname, '../..')

const patterns = [
  [
    'APIキーらしき文字列',
    /AIza[0-9A-Za-z_-]{30,}|\bsk-[A-Za-z0-9_-]{20,}|AKIA[0-9A-Z]{16}|gh[pousr]_[A-Za-z0-9]{30,}/,
  ],
  ['Stripe の鍵', /\b(sk|rk)_(live|test)_[A-Za-z0-9]{16,}|\bwhsec_[A-Za-z0-9]{24,}/],
  ['秘密鍵', /-----BEGIN [A-Z ]*PRIVATE KEY-----/],
  // サンプルとテストで使う明らかなダミー番号(1234、1111 などの並び)は除く。
  ['携帯電話番号', /\b0[789]0[- ]?(?!0000|1111|1234|3333|9876|9999)\d{4}[- ]?\d{4}\b/],
  ['郵便番号', /〒\s*\d{3}-\d{4}/],
  ['個人メールアドレス', /[\w.+-]+@(gmail|yahoo|icloud|outlook|hotmail)\.[a-z.]+/i],
]

const denylistPath = resolve(root, 'private/denylist.txt')
const denylist = existsSync(denylistPath)
  ? readFileSync(denylistPath, 'utf8')
      .split('\n')
      .map((w) => w.trim())
      .filter(Boolean)
  : []

const tracked = () =>
  execFileSync('git', ['ls-files', '-co', '--exclude-standard', '-z'], {
    cwd: root,
    encoding: 'utf8',
  })
    .split('\0')
    .filter(Boolean)

const targets = process.argv.length > 2 ? process.argv.slice(2) : tracked()
const findings = []

for (const target of targets) {
  const path = resolve(root, target)
  const name = relative(root, path)
  if (!existsSync(path)) continue
  // 依存定義のロックファイルは、公開パッケージの作者情報を含むため対象外にする。
  if (/(^|\/)(composer|package)(-lock)?\.(lock|json)$/.test(name)) continue
  if (!statSync(path).isFile() || /\.(png|jpe?g|woff2?|ico|xlsx)$/i.test(name)) continue
  if (/\.(pdf|docx)$/i.test(name)) findings.push(`${name}: 公開対象にできないファイル形式`)
  readFileSync(path, 'utf8')
    .split('\n')
    .forEach((line, i) => {
      for (const [label, re] of patterns)
        if (re.test(line)) findings.push(`${name}:${i + 1}: ${label}`)
      // 一致した語そのものは出力しない（ログに残さないため）。
      if (denylist.some((word) => line.includes(word))) findings.push(`${name}:${i + 1}: 禁止語`)
    })
}

if (findings.length > 0) {
  console.error(findings.join('\n'))
  process.exit(1)
}
console.log(
  `公開安全性チェック: 問題なし（${targets.length} ファイル、禁止語 ${denylist.length} 件）`,
)

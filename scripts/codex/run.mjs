/**
 * Codex への委譲を実行する唯一の入口。
 *
 * モデル・推論レベル・サンドボックスは `.codex/delegation.json` だけで管理する。
 * 指定モデルが使えない場合は失敗させ、別のモデルへは切り替えない。
 *
 * 使い方: node scripts/codex/run.mjs <mode> <task.md> [--cd <作業ディレクトリ>]
 * 結果は reports/codex/<タスクID>/（Git 管理外）に保存する。
 */
import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, realpathSync, statSync, writeFileSync } from 'node:fs'
import { basename, dirname, join, resolve } from 'node:path'

const root = resolve(import.meta.dirname, '../..')
const DEPTH = 'DELEGATION_DEPTH'

/** 利用者向けの失敗。原因と対応をそのまま表示する。 */
function fail(message, code = 1) {
  console.error(`[codex] ${message}`)
  process.exit(code)
}

export function parseArguments(argv) {
  const [mode, taskFile, ...rest] = argv
  if (rest.length === 0) return { mode, taskFile, cwd: undefined }
  if (rest.length !== 2 || rest[0] !== '--cd' || rest[1].startsWith('-')) {
    throw new Error('使い方: run.mjs <mode> <task.md> [--cd <ディレクトリ>]')
  }
  return { mode, taskFile, cwd: rest[1] }
}

/** 指示書の内容は外部へ送るため、専用ディレクトリ直下の通常の Markdown だけを許可する。 */
export function resolveTaskFile(taskFile, tasksDir) {
  if (!taskFile || !existsSync(taskFile) || !existsSync(tasksDir)) return null
  const real = realpathSync(taskFile)
  const isAllowed =
    dirname(real) === realpathSync(tasksDir) && real.endsWith('.md') && statSync(real).isFile()
  return isAllowed ? real : null
}

/** 書き込みを許すのは、このリポジトリに登録された本体以外の worktree の最上位だけ。 */
export function isDedicatedWorktree(workdir, repoRoot) {
  const list = spawnSync('git', ['worktree', 'list', '--porcelain'], {
    cwd: repoRoot,
    encoding: 'utf8',
  })
  const worktrees = [...list.stdout.matchAll(/^worktree (.+)$/gm)]
    .filter((m) => existsSync(m[1]))
    .map((m) => realpathSync(m[1]))
  return workdir !== realpathSync(repoRoot) && worktrees.includes(workdir)
}

/**
 * 子プロセスへ渡す環境変数を必要なものに限る。
 * API キーを引き継ぐと、従量課金の認証で実行される可能性がある。
 */
export function childEnvironment(source) {
  const allowed = [
    'PATH',
    'HOME',
    'USER',
    'SHELL',
    'TMPDIR',
    'LANG',
    'LC_ALL',
    'TERM',
    'CODEX_HOME',
  ]
  const env = Object.fromEntries(allowed.filter((k) => source[k]).map((k) => [k, source[k]]))
  return { ...env, [DEPTH]: '1' }
}

export function isVersionAtLeast(actual, minimum) {
  const parts = (v) => v.split('.').map((n) => Number.parseInt(n, 10))
  const [a, b] = [parts(actual), parts(minimum)]
  for (let i = 0; i < 3; i += 1) if (a[i] !== b[i]) return a[i] > b[i]
  return true
}

/** このプロジェクトのスキーマで使う範囲（型、必須、列挙、追加項目の禁止）を検証する。 */
function assertMatches(value, schema, path) {
  const reject = (reason) => {
    throw new Error(`${path}: ${reason}`)
  }
  if (schema.type === 'object') {
    if (typeof value !== 'object' || value === null || Array.isArray(value))
      reject('object ではありません')
    for (const key of schema.required) if (!(key in value)) reject(`${key} がありません`)
    for (const [key, child] of Object.entries(value)) {
      if (!Object.hasOwn(schema.properties, key)) reject(`不明な項目 ${key}`)
      assertMatches(child, schema.properties[key], `${path}.${key}`)
    }
  } else if (schema.type === 'array') {
    if (!Array.isArray(value)) reject('array ではありません')
    value.forEach((item, i) => assertMatches(item, schema.items, `${path}[${i}]`))
  } else if (schema.type === 'integer') {
    if (!Number.isInteger(value)) reject('整数ではありません')
  } else if (typeof value !== schema.type) {
    reject(`${schema.type} ではありません`)
  }
  if (schema.enum && !schema.enum.includes(value)) reject(`許可されていない値 ${value}`)
}

/** レビュー結果が指定の形になっているかを確認する。形が崩れた結果は採用しない。 */
export function validateReview(text, schema) {
  const review = JSON.parse(text)
  assertMatches(review, schema, 'review')
  return review
}

async function main() {
  // Codex の中からこのスクリプトを呼ぶと委譲が循環するため、1段だけ許可する。
  if (Number(process.env[DEPTH] ?? 0) >= 1) fail('委譲先からの再委譲はできません')

  const config = JSON.parse(readFileSync(join(root, '.codex/delegation.json'), 'utf8'))
  let parsed
  try {
    parsed = parseArguments(process.argv.slice(2))
  } catch (error) {
    fail(error.message)
  }
  const { mode, taskFile, cwd = root } = parsed
  const setting = config.modes[mode]
  if (!setting) fail(`mode は ${Object.keys(config.modes).join(' / ')} のいずれかです`)
  const task = resolveTaskFile(taskFile, join(root, 'reports/codex/tasks'))
  if (!task) fail('指示書は reports/codex/tasks/ 直下の .md を指定してください')

  const workdir = realpathSync(resolve(cwd))
  if (setting.sandbox === 'workspace-write' && !isDedicatedWorktree(workdir, root)) {
    fail('書き込みを伴う委譲は --cd で専用の git worktree を指定してください')
  }

  const version = spawnSync('codex', ['--version'], { encoding: 'utf8' })
  if (version.status !== 0) fail('Codex CLI が見つかりません')
  const installed = version.stdout.trim().split(' ').at(-1)
  if (!isVersionAtLeast(installed, config.minimumCliVersion)) {
    fail(
      `Codex CLI ${config.minimumCliVersion} 以上が必要です（現在 ${installed}）。codex update を実行してください`,
    )
  }
  const env = childEnvironment(process.env)
  const login = spawnSync('codex', ['login', 'status'], { encoding: 'utf8', env })
  // API キー認証は従量課金になるため、ChatGPT アカウントでの認証だけを使う。
  if (login.status !== 0 || !/ChatGPT/.test(`${login.stdout}${login.stderr}`)) {
    fail('ChatGPT アカウントでの認証を確認できません。codex login を実行してください')
  }

  const taskId = `${new Date().toISOString().replace(/[:.]/g, '-')}-${mode}-${basename(task, '.md')}`
  const outDir = join(root, 'reports/codex', taskId)
  mkdirSync(outDir, { recursive: true })
  const resultFile = join(outDir, 'result.txt')

  const args = [
    'exec',
    // 個人設定の MCP サーバー（個人データを扱うものを含む）を読み込ませない。
    '--ignore-user-config',
    '--ephemeral',
    '--model',
    config.model,
    '--sandbox',
    setting.sandbox,
    '-c',
    `model_reasoning_effort="${setting.effort}"`,
    '--cd',
    workdir,
    '--output-last-message',
    resultFile,
    ...(setting.schema ? ['--output-schema', join(root, setting.schema)] : []),
    '-',
  ]

  const startedAt = Date.now()
  const child = spawn('codex', args, {
    stdio: ['pipe', 'pipe', 'pipe'],
    env,
  })
  let log = ''
  child.stdout.on('data', (chunk) => (log += chunk))
  child.stderr.on('data', (chunk) => (log += chunk))
  child.stdin.end(readFileSync(task, 'utf8'))
  let timedOut = false
  const timer = setTimeout(() => {
    timedOut = true
    child.kill('SIGTERM')
  }, config.timeoutMinutes * 60_000)

  const exitCode = await new Promise((done) => child.on('close', done))
  clearTimeout(timer)
  writeFileSync(join(outDir, 'log.txt'), log)

  const meta = {
    taskId,
    mode,
    // 指定値ではなく、CLI が起動時に表示した実際の値を記録する。
    model: /^model: (.+)$/m.exec(log)?.[1] ?? null,
    effort: /^reasoning effort: (.+)$/m.exec(log)?.[1] ?? null,
    sandbox: /^sandbox: (.+)$/m.exec(log)?.[1] ?? null,
    cliVersion: installed,
    workdir,
    commit: spawnSync('git', ['rev-parse', '--short', 'HEAD'], {
      cwd: workdir,
      encoding: 'utf8',
    }).stdout.trim(),
    seconds: Math.round((Date.now() - startedAt) / 1000),
    tokens: Number(/tokens used\s*\n\s*([\d,]+)/.exec(log)?.[1]?.replaceAll(',', '') ?? 0),
    exitCode,
    timedOut,
    status: exitCode === 0 && !timedOut ? 'completed' : 'failed',
  }

  if (meta.status === 'completed' && setting.schema) {
    try {
      const schema = JSON.parse(readFileSync(join(root, setting.schema), 'utf8'))
      meta.findings = validateReview(readFileSync(resultFile, 'utf8'), schema).findings.length
    } catch (error) {
      meta.status = 'invalid-output'
      meta.error = error.message
    }
  }
  writeFileSync(join(outDir, 'meta.json'), `${JSON.stringify(meta, null, 2)}\n`)
  console.log(JSON.stringify({ ...meta, outDir }, null, 2))
  if (meta.status !== 'completed') {
    fail(`失敗しました。原因は ${join(outDir, 'log.txt')} を確認してください`)
  }
}

if (import.meta.main ?? process.argv[1] === import.meta.filename) await main()

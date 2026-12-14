import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { test } from 'node:test'

const hook = new URL('../../scripts/dev/hooks/guard.mjs', import.meta.url).pathname
const run = (input) =>
  spawnSync(process.execPath, [hook], { input: JSON.stringify(input), encoding: 'utf8' }).status

test('リモートへの送信と、変更を失う操作は拒否する', () => {
  for (const command of ['git push origin main', 'git reset --hard HEAD~1', 'git clean -fd']) {
    assert.equal(run({ tool_name: 'Bash', tool_input: { command } }), 2, command)
  }
})

test('通常の操作は許可する', () => {
  assert.equal(run({ tool_name: 'Bash', tool_input: { command: 'git status' } }), 0)
  assert.equal(run({ tool_name: 'Edit', tool_input: { file_path: '/x/app/Models/User.php' } }), 0)
  assert.equal(run({ tool_name: 'Edit', tool_input: { file_path: '/x/.env.example' } }), 0)
})

test('.env と依存ライブラリの編集は拒否する', () => {
  for (const file_path of ['/x/.env', '/x/vendor/a/b.php', '/x/node_modules/a.js']) {
    assert.equal(run({ tool_name: 'Edit', tool_input: { file_path } }), 2, file_path)
  }
})

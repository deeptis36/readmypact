import assert from 'node:assert/strict'
import test from 'node:test'
import { fillQuestion, runAfterConsent } from '../src/questionHelpFlow.ts'

test('question help does not request text until consent is granted', async () => {
  const calls: string[] = []
  const sent = await runAfterConsent(
    () => { calls.push('consent'); return false },
    async () => { calls.push('request') },
  )
  assert.equal(sent, false)
  assert.deepEqual(calls, ['consent'])
})

test('consent is checked before sending question help request', async () => {
  const calls: string[] = []
  const sent = await runAfterConsent(
    () => { calls.push('consent'); return true },
    async () => { calls.push('request') },
  )
  assert.equal(sent, true)
  assert.deepEqual(calls, ['consent', 'request'])
})

test('suggested question fills the query without sending a request', () => {
  const query = { value: '' }
  fillQuestion(query, 'Can you send me the equipment list before I sign?')
  assert.equal(query.value, 'Can you send me the equipment list before I sign?')
})

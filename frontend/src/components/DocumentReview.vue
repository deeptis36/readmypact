<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { fillQuestion, runAfterConsent } from '../questionHelpFlow'

const props = defineProps<{ id: string; csrf: string; readerToken: string; aiAvailable: boolean; busy: boolean }>()
const emit = defineEmits<{ busy: [boolean] }>()
const categories = {
  risks: 'Risks and possible misunderstandings',
  pricing: 'Pricing and payments',
  exceptions: 'Exceptions and conditions',
  coverage: 'Promises and obligations',
}
type Mode = 'local' | 'groq'
type Review = {
  mode: Mode
  skipped: number[]
  questions: string[]
  missing: string[]
  findings: {
    category: keyof typeof categories
    explanation: string
    evidence: { source: string; quote: string; section?: string }[]
  }[]
}
type Citation = { source: string; quote: string }
type AskedItem = { explanation: string; evidence: Citation[] }
type SuggestedQuestion = { question: string; why_it_matters: string; evidence: Citation[]; evidence_gap: string | null }
type QuestionHelp = { purpose: string; asks_of_user: AskedItem[]; ask_readmypact: SuggestedQuestion[]; ask_issuer: SuggestedQuestion[]; no_material_uncertainty: boolean; skipped: number[] }
const result = ref<Review>()
const questionHelp = ref<QuestionHelp>()
const query = ref('')
const pending = ref(false)
const error = ref('')
const expanded = ref(false)
const controller = new AbortController()
onBeforeUnmount(() => {
  controller.abort()
  emit('busy', false)
})

async function review(mode: Mode) {
  if (props.busy || pending.value) return
  pending.value = true
  emit('busy', true)
  error.value = ''
  try {
    const response = await fetch('/member.php/api/v1/documents/' + props.id + '/review', {
      method: 'POST', cache: 'no-store', signal: controller.signal,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
      body: JSON.stringify({ mode, reader_token: props.readerToken, consent: mode === 'groq' }),
    })
    if ([401, 403, 419].includes(response.status)) error.value = 'Please close and reopen the document to review it.'
    else if (response.status === 429) error.value = 'Please wait a minute before trying again.'
    else if (response.status === 422) error.value = await validationMessage(response)
    else if (!response.ok) error.value = 'Review unavailable or evidence could not be verified. Try again later.'
    else {
      result.value = await response.json()
      expanded.value = true
    }
  } catch {
    error.value = 'Could not reach the review service. Please try again.'
  } finally {
    pending.value = false
    emit('busy', false)
  }
}

async function helpAsk() {
  if (props.busy || pending.value) return
  let requestStarted = false
  try {
    await runAfterConsent(
      () => window.confirm('To suggest questions, ReadMyPact will send only the extracted text, with page labels, to Groq. The original file is not sent. Continue?'),
      async () => {
        requestStarted = true
        pending.value = true
        emit('busy', true)
        error.value = ''
        const response = await fetch('/member.php/api/v1/documents/' + props.id + '/review', {
          method: 'POST', cache: 'no-store', signal: controller.signal,
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
          body: JSON.stringify({ mode: 'questions', reader_token: props.readerToken, consent: true }),
        })
        if ([401, 403, 419].includes(response.status)) error.value = 'Please close and reopen the document to review it.'
        else if (response.status === 429) error.value = 'Please wait a minute before trying again.'
        else if (response.status === 422) error.value = await validationMessage(response)
        else if (!response.ok) error.value = 'Question suggestions unavailable or evidence could not be verified. Try again later.'
        else questionHelp.value = await response.json()
      },
    )
  } catch {
    error.value = 'Could not reach the review service. Please try again.'
  } finally {
    if (requestStarted) {
      pending.value = false
      emit('busy', false)
    }
  }
}

async function validationMessage(response: Response): Promise<string> {
  const body = await response.json()
  return body.errors?.document?.[0] ?? body.message ?? 'The review request could not be completed.'
}

function chooseQuestion(question: string) {
  fillQuestion(query, question)
}

async function copyIssuerQuestions() {
  if (!questionHelp.value) return
  const text = questionHelp.value.ask_issuer.map(item => item.question).join('\n')
  await navigator.clipboard.writeText(text)
}
</script>

<template>
  <section aria-label="Document review">
    <div class="actions">
      <button v-if="aiAvailable" :disabled="busy || pending" @click="helpAsk">Help me ask a question</button>
      <button :disabled="busy || pending" @click="review('local')">Check keywords locally</button>
      <button v-if="aiAvailable" :disabled="busy || pending" @click="review('groq')">Send text to Groq for AI review</button>
      <button v-if="result" :aria-expanded="expanded" @click="expanded = !expanded">{{ expanded ? 'Hide' : 'Show' }} review</button>
      <span v-if="pending" role="status">Reviewing text…</span>
    </div>
    <small v-if="aiAvailable">AI review shares all extracted text with Groq, including any personal or confidential details.</small>
    <p v-if="error" role="alert">{{ error }}</p>
    <div v-if="result && expanded" class="results">
      <strong>{{ result.mode === 'local' ? 'Selected English keyword matches' : 'AI review' }}</strong>
      <p>Only extracted text was checked. Scans, images and formatting are excluded. Check the original for errors and omissions. This does not verify authenticity or provide legal advice.</p>
      <p v-if="result.skipped.length" class="warning">Pages without readable text — {{ result.skipped.join(', ') }}</p>
      <h3>Questions to ask before signing</h3>
      <ul><li v-for="question in result.questions" :key="question">{{ question }}</li></ul>
      <template v-for="(label, key) in categories" :key="key">
        <h3>{{ label }}</h3>
        <p v-if="!result.findings.some(f => f.category === key)">No matches found. Check the original to confirm.</p>
        <div v-for="(item, index) in result.findings.filter(f => f.category === key)" :key="index" :class="{ warning: key === 'risks' }">
          <p>{{ item.explanation }}</p>
          <blockquote v-for="(cite, i) in item.evidence" :key="i">
            “{{ cite.quote }}”
            <small>{{ cite.source }}{{ cite.section ? ' · ' + cite.section : '' }}</small>
          </blockquote>
        </div>
      </template>
      <template v-if="result.missing.length">
        <h3>Unclear or missing details</h3>
        <ul><li v-for="detail in result.missing" :key="detail">{{ detail }}</li></ul>
      </template>
    </div>
    <div v-if="questionHelp" class="results">
      <strong>What this document asks of you</strong>
      <p><b>What it is for:</b> {{ questionHelp.purpose }}</p>
      <ul v-if="questionHelp.asks_of_user.length" class="asked-items">
        <li v-for="(item, index) in questionHelp.asks_of_user" :key="index">
          <p>{{ item.explanation }}</p>
          <blockquote v-for="(cite, citeIndex) in item.evidence" :key="citeIndex">“{{ cite.quote }}” <small>{{ cite.source }}</small></blockquote>
        </li>
      </ul>
      <p v-if="questionHelp.no_material_uncertainty && !questionHelp.skipped.length">No material uncertainty was found in the supplied text.</p>
      <p v-if="questionHelp.skipped.length" class="warning">Review is partial. Pages that couldn’t be checked: {{ questionHelp.skipped.join(', ') }}.</p>
      <label class="query-label">Your question
        <textarea v-model="query" rows="3" placeholder="Choose an Ask ReadMyPact suggestion or write your own question"></textarea>
      </label>
      <h3>Ask ReadMyPact</h3>
      <p v-if="!questionHelp.ask_readmypact.length">No text-based question to suggest.</p>
      <article v-for="(item, index) in questionHelp.ask_readmypact" :key="index" class="suggestion">
        <button class="suggestion-question" @click="chooseQuestion(item.question)">{{ item.question }}</button>
        <p>{{ item.why_it_matters }}</p>
        <blockquote v-for="(cite, citeIndex) in item.evidence" :key="citeIndex">“{{ cite.quote }}” <small>{{ cite.source }}</small></blockquote>
        <p v-if="item.evidence_gap" class="warning">{{ item.evidence_gap }}</p>
      </article>
      <h3>Ask the issuer</h3>
      <button v-if="questionHelp.ask_issuer.length" @click="copyIssuerQuestions">Copy questions for the issuer</button>
      <p v-if="!questionHelp.ask_issuer.length">No issuer-specific question to suggest.</p>
      <article v-for="(item, index) in questionHelp.ask_issuer" :key="index" class="suggestion">
        <p><strong>{{ item.question }}</strong></p>
        <p>{{ item.why_it_matters }}</p>
        <blockquote v-for="(cite, citeIndex) in item.evidence" :key="citeIndex">“{{ cite.quote }}” <small>{{ cite.source }}</small></blockquote>
        <p v-if="item.evidence_gap" class="warning">{{ item.evidence_gap }}</p>
      </article>
    </div>
  </section>
</template>

<style scoped>
section { background: #eff8f7; padding: 12px 20px; line-height: 1.5; overflow-wrap: anywhere }
.actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center }
button { padding: 7px 12px; border-radius: 8px; background: white; color: var(--teal); font-weight: 650 }
button:first-child { background: var(--mint); color: var(--navy) }
button:disabled { opacity: .55 }
small { display: block; color: #425870; margin-top: 5px }
.results { margin-top: 12px; padding: 16px; background: white; border-radius: 10px; max-height: 52dvh; overflow: auto }
h3 { margin: 16px 0 6px; font-size: 1.05rem }
ul { list-style: disc; padding-left: 22px }
.warning { background: #fff3db; padding: 10px; border-left: 4px solid #ca7908; margin: 8px 0 }
blockquote { margin: 6px 0 12px 14px; font-family: var(--serif) }
small { font-family: system-ui, sans-serif }
[role=alert] { color: #9c2733 }
.query-label { display: block; margin-top: 14px; font-weight: 650 }
textarea { display: block; width: 100%; margin-top: 5px; padding: 10px; font: inherit; border: 1px solid #bbc9d7; border-radius: 8px; resize: vertical }
.suggestion { border-top: 1px solid var(--line); padding: 8px 0 }
.suggestion-question { white-space: normal; text-align: left }
.asked-items { list-style: decimal; padding-left: 24px }
</style>

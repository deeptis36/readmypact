<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue'
import { fillQuestion } from '../questionHelpFlow'

const props = defineProps<{ id: string; csrf: string; readerToken: string; aiAvailable: boolean; busy: boolean }>()
const emit = defineEmits<{ busy: [boolean]; highlights: [string[]]; view: ['document' | 'concerns'] }>()
const categories = { risks: 'Possible problems', pricing: 'Rent and payments', exceptions: 'Exceptions and special rules', coverage: 'What each person must do' }
type Review = { mode: 'local' | 'groq'; skipped: number[]; questions: string[]; missing: string[]; findings: { category: keyof typeof categories; explanation: string; evidence: { source: string; quote: string; section?: string }[] }[] }
type Citation = { source: string; quote: string }
type SuggestedQuestion = { question: string; why_it_matters: string; evidence: Citation[]; evidence_gap: string | null }
type QuestionHelp = { purpose: string; asks_of_user: { explanation: string; evidence: Citation[] }[]; ask_readmypact: SuggestedQuestion[]; ask_issuer: SuggestedQuestion[]; no_material_uncertainty: boolean; skipped: number[] }
const result = ref<Review>()
const questionHelp = ref<QuestionHelp>()
const query = ref('')
const pending = ref(false)
const error = ref('')
const expanded = ref(false)
const activeView = ref<'document' | 'concerns'>('document')
const consentOpen = ref(false)
const questionButton = ref<HTMLButtonElement>()
const consentContinue = ref<HTMLButtonElement>()
const refreshRequested = ref(false)
const controller = new AbortController()
onBeforeUnmount(() => { controller.abort(); emit('busy', false) })

async function reviewLocal() {
  if (props.busy || pending.value) return
  pending.value = true; emit('busy', true); error.value = ''
  try {
    const response = await fetch('/member.php/api/v1/documents/' + props.id + '/review', {
      method: 'POST', cache: 'no-store', signal: controller.signal,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
      body: JSON.stringify({ mode: 'local', reader_token: props.readerToken }),
    })
    if ([401, 403, 419].includes(response.status)) error.value = 'Your reading session has ended. Close and reopen the document to continue.'
    else if (response.status === 429) error.value = 'Please wait a minute, then try again.'
    else if (response.status === 422) error.value = await validationMessage(response)
    else if (!response.ok) error.value = 'We couldn’t check the document. Please try again.'
    else { result.value = await response.json(); questionHelp.value = undefined; expanded.value = true; activeView.value = 'concerns'; emit('view', 'concerns') }
  } catch { error.value = 'We couldn’t connect. Please try again.' }
  finally { pending.value = false; emit('busy', false) }
}

async function helpAsk() {
  if (props.busy || pending.value) return
  refreshRequested.value = false
  consentOpen.value = true
  await nextTick()
  consentContinue.value?.focus()
}

async function refreshSuggestions() {
  if (props.busy || pending.value) return
  refreshRequested.value = true
  consentOpen.value = true
  await nextTick()
  consentContinue.value?.focus()
}

function closeConsent() {
  consentOpen.value = false
  void nextTick(() => questionButton.value?.focus())
}

function keepConsentFocus(event: KeyboardEvent) {
  if (event.key !== 'Tab') return
  const buttons = [
    document.querySelector<HTMLButtonElement>('.consent-cancel'),
    consentContinue.value,
  ].filter((button): button is HTMLButtonElement => Boolean(button))
  const first = buttons[0]
  const last = buttons.at(-1)
  if (!first || !last) return
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault(); last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault(); first.focus()
  }
}

async function confirmQuestionHelp() {
  consentOpen.value = false
  if (props.busy || pending.value) return
  try {
    pending.value = true; emit('busy', true); error.value = ''
    const response = await fetch('/member.php/api/v1/documents/' + props.id + '/review', {
      method: 'POST', cache: 'no-store', signal: controller.signal,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
      body: JSON.stringify({ mode: 'questions', reader_token: props.readerToken, consent: true, refresh: refreshRequested.value }),
    })
    if ([401, 403, 419].includes(response.status)) error.value = 'Your reading session has ended. Close and reopen the document to continue.'
    else if (response.status === 429) error.value = 'Please wait a minute, then try again.'
    else if (response.status === 422) error.value = await validationMessage(response)
    else if (!response.ok) error.value = 'We couldn’t find question ideas. Please try again.'
    else {
      questionHelp.value = await response.json()
      result.value = undefined
      activeView.value = 'concerns'
      emit('view', 'concerns')
      const citations = [
        ...questionHelp.value.asks_of_user.flatMap(item => item.evidence),
        ...questionHelp.value.ask_readmypact.flatMap(item => item.evidence),
        ...questionHelp.value.ask_issuer.flatMap(item => item.evidence),
      ]
      const quotes = [...new Set(citations.map(item => item.quote).filter(Boolean))]
      emit('highlights', quotes)
    }
  } catch { error.value = 'We couldn’t connect. Please try again.' }
  finally { pending.value = false; emit('busy', false) }
}

async function validationMessage(response: Response): Promise<string> {
  const body = await response.json()
  return body.errors?.document?.[0] ?? body.message ?? 'The request could not be completed.'
}
function chooseQuestion(question: string) { fillQuestion(query, question) }
</script>

<template>
  <section aria-label="Document help">
    <div class="actions">
      <button v-if="aiAvailable && activeView === 'document'" ref="questionButton" class="action primary" :disabled="busy || pending" @click="helpAsk">What Should I Know?</button>
      <button v-if="activeView === 'concerns'" class="action primary" @click="activeView = 'document'; emit('view', 'document')">Back to document</button>
      <button v-if="activeView === 'concerns' && questionHelp" class="action" :disabled="busy || pending" @click="refreshSuggestions">Refresh suggestions</button>
      <button class="action" :disabled="busy || pending" @click="reviewLocal">Spot Important Details</button>
      <span v-if="pending" role="status">Checking text…</span>
    </div>
    <p v-if="activeView === 'document'">Read the document below. Choose “What Should I Know?” to see questions and details you may want to check.</p>
    <template v-if="activeView === 'document'">
      <label class="query-label" for="document-question">Your question</label>
      <textarea id="document-question" v-model="query" rows="3" placeholder="Type your question here"></textarea>
      <small v-if="aiAvailable">We’ll show a saved review if you already have one. For a new review, ReadMyPact sends the text it can read to Groq, an AI service. It could include personal details; your original file is not sent.</small>
      <small v-else>Question ideas are not available right now. You can still write your question here.</small>
    </template>
    <p v-if="error" role="alert">{{ error }}</p>

    <div v-if="result && expanded && activeView === 'concerns'" class="results concern-results" aria-live="polite">
      <strong>Details we found</strong>
      <p>We checked the readable text for common keywords. We may miss details in scanned pages, pictures, or the page layout. Check the original document too.</p>
      <p v-if="result.skipped.length" class="warning">We couldn’t read text on these pages: {{ result.skipped.join(', ') }}.</p>
      <h3>Questions you may want to ask</h3><ul><li v-for="q in result.questions" :key="q">{{ q }}</li></ul>
      <template v-for="(label, key) in categories" :key="key">
        <h3>{{ label }}</h3>
        <p v-if="!result.findings.some(f => f.category === key)">We didn’t find a match here. Please check the document yourself too.</p>
        <div v-for="(item, index) in result.findings.filter(f => f.category === key)" :key="index" :class="{ warning: key === 'risks' }">
          <p>{{ item.explanation }}</p>
          <blockquote v-for="(cite, i) in item.evidence" :key="i">“{{ cite.quote }}” <small>{{ cite.source }}{{ cite.section ? ' · ' + cite.section : '' }}</small></blockquote>
        </div>
      </template>
    </div>
    <Transition name="view">
    <div v-if="questionHelp && activeView === 'concerns'" class="results concern-results" aria-live="polite">
      <h2>What you may want to check</h2><p>{{ questionHelp.purpose }}</p>
      <h3>Things that may need clarification</h3>
      <ul><li v-for="(item, i) in questionHelp.asks_of_user" :key="i">{{ item.explanation }}<blockquote v-for="(cite, j) in item.evidence" :key="j">“{{ cite.quote }}” <small>{{ cite.source }}</small></blockquote></li></ul>
      <p v-if="questionHelp.no_material_uncertainty && !questionHelp.skipped.length">We didn’t find anything unclear in the text we could read.</p>
      <p v-if="questionHelp.skipped.length" class="warning">We couldn’t check pages {{ questionHelp.skipped.join(', ') }}.</p>
      <h3>Questions you may want to ask</h3>
      <article v-for="(item, i) in questionHelp.ask_readmypact" :key="i"><button class="suggestion" @click="chooseQuestion(item.question)">{{ item.question }}</button><p>{{ item.why_it_matters }}</p><blockquote v-for="(cite, j) in item.evidence" :key="j">“{{ cite.quote }}” <small>{{ cite.source }}</small></blockquote><p v-if="item.evidence_gap">{{ item.evidence_gap }}</p></article>
      <h3>Questions for the other person or company</h3>
      <article v-for="(item, i) in questionHelp.ask_issuer" :key="i"><p><b>{{ item.question }}</b> — {{ item.why_it_matters }}</p><blockquote v-for="(cite, j) in item.evidence" :key="j">“{{ cite.quote }}” <small>{{ cite.source }}</small></blockquote></article>
    </div>
    </Transition>

    <Transition name="consent">
      <div v-if="consentOpen" class="consent-backdrop" @click.self="closeConsent" @keydown.esc="closeConsent" @keydown="keepConsentFocus">
        <section class="consent-box" role="dialog" aria-modal="true" aria-labelledby="consent-title" aria-describedby="consent-description">
          <div class="consent-icon" aria-hidden="true">✓</div>
          <h2 id="consent-title">Before we check your document</h2>
          <p id="consent-description">{{ refreshRequested ? 'To create fresh suggestions, ReadMyPact will send the text it can read to Groq, an AI service. This text could include personal or private details. We don’t send your original file.' : 'We’ll first check for a saved review. If there isn’t one, ReadMyPact will send the text it can read to Groq, an AI service. That text could include personal or private details. We don’t send your original file.' }}</p>
          <p class="consent-note">Only continue if you’re comfortable sharing the readable text.</p>
          <div class="consent-actions">
            <button class="consent-cancel" @click="closeConsent">Cancel</button>
            <button ref="consentContinue" class="consent-continue" @click="confirmQuestionHelp">Continue</button>
          </div>
        </section>
      </div>
    </Transition>
  </section>
</template>

<style scoped>
section { background: #eff8f7; padding: 12px 20px; line-height: 1.5; overflow-wrap: anywhere }
.actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center }
.actions > .action { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; padding: 10px 16px; border: 1px solid #dce8ec; border-radius: 10px; background: #fff; color: #006f69; font: inherit; font-weight: 700; cursor: pointer }
.actions > .action.primary { background: #55e0c5; border-color: #55e0c5; color: #062242 }
.actions > .action:disabled { opacity: .55; cursor: wait }
small { display: block; color: #425870; margin-top: 5px }
.results { margin-top: 12px; padding: 16px; background: white; border-radius: 10px; max-height: 52dvh; overflow: auto }
.concern-results { min-height: 220px }
.concern-results h2 { margin: 0 0 8px; font-size: 1.3rem; line-height: 1.3; letter-spacing: normal }
.concern-results ul { margin: 8px 0 16px; padding-left: 24px }
.concern-results li { display: list-item; padding: 12px 0; border-top: 1px solid #dce5ed; counter-increment: none }
.concern-results li::before { content: none; display: none }
.concern-results li blockquote { margin-left: 0; padding-left: 12px; border-left: 3px solid #d7e8e4 }
.concern-results article { padding: 12px 0; border-top: 1px solid #dce5ed }
.concern-results article p { margin: 8px 0 }
.view-enter-active, .view-leave-active { transition: opacity .2s ease, transform .2s ease }
.view-enter-from, .view-leave-to { opacity: 0; transform: translateY(8px) }
h3 { margin: 16px 0 6px; font-size: 1.05rem }
ul { list-style: disc; padding-left: 22px }
.warning { background: #fff3db; padding: 10px; border-left: 4px solid #ca7908; margin: 8px 0 }
blockquote { margin: 6px 0 12px 14px; font-family: var(--serif) }
.query-label { display: block; margin-top: 10px; font-weight: 650 }
textarea { display: block; width: 100%; margin-top: 5px; padding: 10px; font: inherit; border: 1px solid #bbc9d7; border-radius: 8px; resize: vertical }
[role=alert] { color: #9c2733 }
.suggestion { display: inline-block; padding: 7px 12px; border-radius: 8px; background: white; color: var(--teal); font: inherit; font-weight: 650; white-space: normal; text-align: left }
.consent-backdrop { position: fixed; inset: 0; z-index: 10000; display: grid; place-items: center; padding: 20px; background: rgb(4 18 35 / 68%); backdrop-filter: blur(5px) }
.consent-box { width: min(100%, 460px); padding: 28px; border: 1px solid #d9e9e7; border-radius: 20px; background: #fff; box-shadow: 0 24px 80px rgb(0 0 0 / 28%); text-align: left; animation: consent-pop .22s ease-out both }
.consent-icon { display: grid; width: 42px; height: 42px; place-items: center; border-radius: 50%; background: #d9faf2; color: #00766d; font-size: 22px; font-weight: 800 }
.consent-box h2 { margin: 16px 0 8px; color: var(--navy); font-size: 1.3rem }
.consent-box p { color: #334a62 }
.consent-box .consent-note { margin: 14px 0 22px; padding: 10px 12px; border-left: 3px solid #e0aa43; background: #fff8e9; font-size: .92rem }
.consent-actions { display: flex; justify-content: flex-end; gap: 10px }
.consent-actions button { min-height: 42px; padding: 9px 16px; border: 1px solid #cbd9df; border-radius: 9px; font: inherit; font-weight: 700; cursor: pointer }
.consent-cancel { background: white; color: #315068 }
.consent-actions .consent-continue { border-color: #006f69; background: #006f69; color: white }
.consent-actions button:focus-visible { outline: 3px solid #78cfc2; outline-offset: 3px }
.consent-enter-active, .consent-leave-active { transition: opacity .18s ease }
.consent-enter-from, .consent-leave-to { opacity: 0 }
@keyframes consent-pop { from { opacity: 0; transform: translateY(10px) scale(.97) } to { opacity: 1; transform: translateY(0) scale(1) } }
@media (prefers-reduced-motion: reduce) { .consent-box { animation: none } .consent-enter-active, .consent-leave-active, .view-enter-active, .view-leave-active { transition: none } }
</style>

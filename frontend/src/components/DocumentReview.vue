<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref } from 'vue'
import { fillQuestion } from '../questionHelpFlow'

const props = defineProps<{ id: string; csrf: string; readerToken: string; aiAvailable: boolean; busy: boolean }>()
const emit = defineEmits<{ busy: [boolean]; highlights: [string[]]; view: ['document' | 'concerns'] }>()
const categories = { risks: 'Possible problems', pricing: 'Rent and payments', exceptions: 'Exceptions and special rules', coverage: 'What each person must do' }
type Review = { mode: 'local' | 'groq'; skipped: number[]; questions: string[]; missing: string[]; findings: { category: keyof typeof categories; explanation: string; evidence: { source: string; quote: string; section?: string; original_quote?: string }[] }[] }
type Citation = { source: string; quote: string; original_quote?: string }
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
const selectedLanguage = ref('')
const translatedReview = ref<Review | QuestionHelp>()
const translatedLabels = ref<Record<string, string>>()
const translatedHash = ref('')
const useTranslation = ref(false)
const translating = ref(false)
const displayHelp = computed(() => useTranslation.value && translatedHash.value === JSON.stringify(questionHelp.value) ? translatedReview.value as QuestionHelp : questionHelp.value)
const displayLocal = computed(() => useTranslation.value && translatedHash.value === JSON.stringify(result.value) ? translatedReview.value as Review : result.value)
const ui = computed<Record<string, string>>(() => translatedLabels.value && useTranslation.value ? translatedLabels.value : {
  back: 'Back to document', refresh: 'Refresh suggestions', spot: 'Spot Important Details', translate: 'Translate',
  show_english: 'Show English', choose_language: 'Choose a language', translating: 'Translating review…', checking: 'Checking text…',
  heading: 'What you may want to check', purpose: 'About this document', clarification: 'Things that may need clarification',
  nothing_unclear: 'We didn’t find anything unclear in the text we could read.', skipped_before: 'We couldn’t check pages', skipped_after: '.',
  questions: 'Questions you may want to ask', issuer: 'Questions for the other person or company', original_wording: 'See original wording',
  translation_notice: 'This translation was made by AI. Check important wording against the original document.',
  translation_sharing: 'Translation sends the review and its quoted text to Groq. The original file is not sent.', details_found: 'Details we found',
  local_note: 'We checked the readable text for common keywords. We may miss details in scanned pages, pictures, or the page layout. Check the original document too.',
  no_match: 'We didn’t find a match here. Please check the document yourself too.', category_risks: 'Possible problems',
  category_pricing: 'Rent and payments', category_exceptions: 'Exceptions and special rules', category_coverage: 'What each person must do',
})
const languages = [
  ['hi', 'हिन्दी (Hindi)'], ['bn', 'বাংলা (Bengali)'], ['ta', 'தமிழ் (Tamil)'], ['te', 'తెలుగు (Telugu)'],
  ['mr', 'मराठी (Marathi)'], ['gu', 'ગુજરાતી (Gujarati)'], ['kn', 'ಕನ್ನಡ (Kannada)'], ['ml', 'മലയാളം (Malayalam)'],
  ['pa', 'ਪੰਜਾਬੀ (Punjabi)'], ['ur', 'اردو (Urdu)'], ['es', 'Español (Spanish)'], ['fr', 'Français (French)'], ['ar', 'العربية (Arabic)'],
] as const
const controller = new AbortController()
onBeforeUnmount(() => { controller.abort(); emit('busy', false) })

async function reviewLocal() {
  if (props.busy || pending.value) return
  useTranslation.value = false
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

async function translatePage() {
  if (useTranslation.value && translatedReview.value) {
    useTranslation.value = false
    return
  }
  if (!selectedLanguage.value || translating.value || props.busy || pending.value) return
  const sourceReview = questionHelp.value ?? result.value
  if (!sourceReview) return
  translating.value = true
  emit('busy', true)
  error.value = ''
  try {
    const response = await fetch('/member.php/api/v1/documents/' + props.id + '/review', {
      method: 'POST', cache: 'no-store', signal: controller.signal,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
      body: JSON.stringify({ mode: 'translate', language: selectedLanguage.value, reader_token: props.readerToken, review: sourceReview }),
    })
    if ([401, 403, 419].includes(response.status)) error.value = 'Your reading session has ended. Close and reopen the document to continue.'
    else if (response.status === 429) error.value = 'Please wait a minute, then try again.'
    else if (!response.ok) error.value = 'We couldn’t translate this review. Please try again.'
    else {
      const data = await response.json()
      translatedReview.value = data.review
      translatedLabels.value = data.labels
      translatedHash.value = JSON.stringify(sourceReview)
      useTranslation.value = true
    }
  } catch { error.value = 'We couldn’t connect. Please try again.' }
  finally { translating.value = false; emit('busy', false) }
}

function changeLanguage(language: string) {
  selectedLanguage.value = language
  useTranslation.value = false
}

function languageChanged(event: Event) {
  changeLanguage((event.target as HTMLSelectElement).value)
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
      <button v-if="activeView === 'concerns'" class="action primary" @click="activeView = 'document'; emit('view', 'document')">{{ ui.back }}</button>
      <button v-if="activeView === 'concerns' && questionHelp" class="action" :disabled="busy || pending" @click="refreshSuggestions">{{ ui.refresh }}</button>
      <button class="action" :disabled="busy || pending" @click="reviewLocal">{{ ui.spot }}</button>
      <span v-if="pending || translating" role="status">{{ translating ? ui.translating : ui.checking }}</span>
    </div>
    <div v-if="activeView === 'concerns' && (questionHelp || result)" class="translation-tools">
      <label for="review-language">{{ ui.choose_language }}</label>
      <select id="review-language" :value="selectedLanguage" @change="languageChanged">
        <option value="">—</option>
        <option v-for="[code, name] in languages" :key="code" :value="code">{{ name }}</option>
      </select>
      <button class="action translate-action" :disabled="!selectedLanguage || translating || pending || busy" @click="translatePage">{{ useTranslation ? ui.show_english : ui.translate }}</button>
    </div>
    <small v-if="activeView === 'concerns' && (questionHelp || result)" class="translation-note">{{ ui.translation_sharing }}</small>
    <p v-if="activeView === 'document'">Read the document below. Choose “What Should I Know?” to see questions and details you may want to check.</p>
    <template v-if="activeView === 'document'">
      <label class="query-label" for="document-question">Your question</label>
      <textarea id="document-question" v-model="query" rows="3" placeholder="Type your question here"></textarea>
      <small v-if="aiAvailable">We’ll show a saved review if you already have one. For a new review, ReadMyPact sends the text it can read to Groq, an AI service. It could include personal details; your original file is not sent.</small>
      <small v-else>Question ideas are not available right now. You can still write your question here.</small>
    </template>
    <p v-if="error" role="alert">{{ error }}</p>

    <div v-if="displayLocal && expanded && activeView === 'concerns'" class="results concern-results" aria-live="polite">
      <h2>{{ ui.details_found }}</h2>
      <p>{{ ui.local_note }}</p>
      <p v-if="displayLocal.skipped.length" class="warning">{{ ui.skipped_before }} {{ displayLocal.skipped.join(', ') }}{{ ui.skipped_after }}</p>
      <h3>{{ ui.questions }}</h3><ul><li v-for="q in displayLocal.questions" :key="q">{{ q }}</li></ul>
      <template v-for="(label, key) in categories" :key="key">
        <h3>{{ ui['category_' + key] || label }}</h3>
        <p v-if="!displayLocal.findings.some(f => f.category === key)">{{ ui.no_match }}</p>
        <div v-for="(item, index) in displayLocal.findings.filter(f => f.category === key)" :key="index" :class="{ warning: key === 'risks' }">
          <p>{{ item.explanation }}</p>
          <blockquote v-for="(cite, i) in item.evidence" :key="i">“{{ cite.quote }}” <small>{{ cite.source }}{{ cite.section ? ' · ' + cite.section : '' }}</small><details v-if="cite.original_quote"><summary>{{ ui.original_wording }}</summary>{{ cite.original_quote }}</details></blockquote>
        </div>
      </template>
      <p v-if="useTranslation" class="translation-disclaimer">{{ ui.translation_notice }}</p>
    </div>
    <Transition name="view">
    <div v-if="displayHelp && activeView === 'concerns'" class="results concern-results" aria-live="polite">
      <h2>{{ ui.heading }}</h2><p><b>{{ ui.purpose }}:</b> {{ displayHelp.purpose }}</p>
      <h3>{{ ui.clarification }}</h3>
      <ul><li v-for="(item, i) in displayHelp.asks_of_user" :key="i">{{ item.explanation }}<blockquote v-for="(cite, j) in item.evidence" :key="j">“{{ cite.quote }}” <small>{{ cite.source }}</small><details v-if="cite.original_quote"><summary>{{ ui.original_wording }}</summary>{{ cite.original_quote }}</details></blockquote></li></ul>
      <p v-if="displayHelp.no_material_uncertainty && !displayHelp.skipped.length">{{ ui.nothing_unclear }}</p>
      <p v-if="displayHelp.skipped.length" class="warning">{{ ui.skipped_before }} {{ displayHelp.skipped.join(', ') }}{{ ui.skipped_after }}</p>
      <h3>{{ ui.questions }}</h3>
      <article v-for="(item, i) in displayHelp.ask_readmypact" :key="i"><button class="suggestion" @click="chooseQuestion(item.question)">{{ item.question }}</button><p>{{ item.why_it_matters }}</p><blockquote v-for="(cite, j) in item.evidence" :key="j">“{{ cite.quote }}” <small>{{ cite.source }}</small><details v-if="cite.original_quote"><summary>{{ ui.original_wording }}</summary>{{ cite.original_quote }}</details></blockquote><p v-if="item.evidence_gap">{{ item.evidence_gap }}</p></article>
      <h3>{{ ui.issuer }}</h3>
      <article v-for="(item, i) in displayHelp.ask_issuer" :key="i"><p><b>{{ item.question }}</b> — {{ item.why_it_matters }}</p><blockquote v-for="(cite, j) in item.evidence" :key="j">“{{ cite.quote }}” <small>{{ cite.source }}</small><details v-if="cite.original_quote"><summary>{{ ui.original_wording }}</summary>{{ cite.original_quote }}</details></blockquote></article>
      <p v-if="useTranslation" class="translation-disclaimer">{{ ui.translation_notice }}</p>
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
section { background: #eff8f7; padding: 18px clamp(16px, 3vw, 28px); font-size: 18px; line-height: 1.65; overflow-wrap: anywhere }
.actions { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 12px }
.actions > .action { display: inline-flex; align-items: center; justify-content: center; min-height: 52px; padding: 11px 18px; border: 1px solid #cbdde1; border-radius: 10px; background: #fff; color: #00635c; font: inherit; font-size: 17px; font-weight: 700; cursor: pointer }
.actions > .action.primary { background: #55e0c5; border-color: #55e0c5; color: #062242 }
.actions > .action:disabled { opacity: .55; cursor: wait }
.translation-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 10px 0 2px }
.translation-tools label { font-weight: 700 }
.translation-tools select { min-width: 210px; min-height: 50px; padding: 8px 38px 8px 12px; border: 1px solid #9aafb9; border-radius: 9px; background: white; color: var(--ink); font: inherit; font-size: 16px }
.translate-action { min-height: 50px !important }
.translation-note { margin: 4px 0 10px }
.translation-disclaimer { margin-top: 22px; padding: 12px 14px; border-left: 4px solid #7b9b18; background: #f4f7e8; font-size: 16px }
details { margin-top: 8px; color: #344b62; font: 15px/1.55 'Segoe UI', Arial, sans-serif }
summary { width: fit-content; color: #005c56; font-weight: 650; cursor: pointer; text-decoration: underline; text-underline-offset: 3px }
small { display: block; color: #344b62; margin-top: 7px; font-size: 15px; line-height: 1.55 }
.results { margin-top: 14px; padding: clamp(18px, 3vw, 28px); background: white; border: 1px solid #e0e8ec; border-radius: 12px }
.concern-results h2 { margin: 0 0 12px; font-size: 1.5rem; line-height: 1.35; letter-spacing: normal }
.concern-results ul { margin: 12px 0 20px; padding-left: 28px }
.concern-results li { display: list-item; padding: 16px 8px 16px 4px; border-top: 1px solid #dce5ed; counter-increment: none }
.concern-results li::before { content: none; display: none }
.concern-results li blockquote { margin-left: 0; padding-left: 12px; border-left: 3px solid #d7e8e4 }
.concern-results article { padding: 16px 0; border-top: 1px solid #dce5ed }
.concern-results article p { margin: 10px 0 }
.view-enter-active, .view-leave-active { transition: opacity .2s ease, transform .2s ease }
.view-enter-from, .view-leave-to { opacity: 0; transform: translateY(8px) }
h3 { margin: 22px 0 8px; font-size: 1.2rem; line-height: 1.4 }
ul { list-style: disc; padding-left: 24px }
.warning { background: #fff3db; padding: 10px; border-left: 4px solid #ca7908; margin: 8px 0 }
blockquote { margin: 10px 0 12px 14px; font-family: var(--serif); font-size: 17px; line-height: 1.65 }
.query-label { display: block; margin-top: 10px; font-weight: 650 }
textarea { display: block; width: 100%; margin-top: 5px; padding: 10px; font: inherit; border: 1px solid #bbc9d7; border-radius: 8px; resize: vertical }
[role=alert] { color: #9c2733 }
.suggestion { display: inline-block; min-height: 48px; padding: 9px 14px; border: 1px solid #cbdde1; border-radius: 8px; background: white; color: var(--teal); font: inherit; font-weight: 700; white-space: normal; text-align: left }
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
@media (max-width: 600px) {
  section { padding: 14px }
  .actions { gap: 8px }
  .actions > .action { min-height: 50px; padding: 9px 12px; font-size: 16px }
  .concern-results h2 { font-size: 1.35rem }
}
</style>

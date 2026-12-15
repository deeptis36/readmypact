<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'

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
const result = ref<Review>()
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
    else if (response.status === 422) error.value = (await response.json()).message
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
</script>

<template>
  <section aria-label="Document review">
    <div class="actions">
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
</style>

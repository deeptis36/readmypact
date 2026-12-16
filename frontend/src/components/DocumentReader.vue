<script setup lang="ts">
import DocumentReview from './DocumentReview.vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps<{ item: { id: string; name: string }; token: string; googleAccount: boolean }>()
const emit = defineEmits<{ close: []; expired: [] }>()
const modal = ref<HTMLDialogElement>()
const password = ref('')
const needsLegacy = ref(false)
const legacyPassword = ref('')
let readerToken: string | undefined
const error = ref('')
const busy = ref(false)
const reviewing = ref(false)
const reviewView = ref<'document' | 'concerns'>('document')
const view = ref<{ reader_token: string; ai_available: boolean; page: number; pages: number; image?: string; text?: string }>()
const highlights = ref<string[]>([])
const controller = new AbortController()

function normalizedWithOffsets(value: string) {
  let normalized = ''
  const offsets: number[] = []
  let pendingSpace = false
  for (let i = 0; i < value.length; i++) {
    if (/\s/.test(value[i])) { pendingSpace = normalized.length > 0; continue }
    if (pendingSpace) { normalized += ' '; offsets.push(i - 1) }
    pendingSpace = false
    normalized += value[i].toLocaleLowerCase()
    offsets.push(i)
  }
  return { normalized, offsets }
}

const textParts = computed(() => {
  const text = view.value?.text ?? ''
  if (!text || !highlights.value.length) return [{ text, marked: false }]
  const mapped = normalizedWithOffsets(text)
  const ranges: { start: number; end: number }[] = []
  for (const quote of highlights.value) {
    const needle = normalizedWithOffsets(quote).normalized
    if (!needle) continue
    let from = 0
    while (true) {
      const at = mapped.normalized.indexOf(needle, from)
      if (at < 0) break
      const start = mapped.offsets[at]
      const end = mapped.offsets[at + needle.length - 1] + 1
      if (start !== undefined && end > start) ranges.push({ start, end })
      from = at + needle.length
    }
  }
  ranges.sort((a, b) => a.start - b.start)
  const merged = ranges.reduce((out, range) => {
    const previous = out[out.length - 1]
    if (previous && range.start <= previous.end) previous.end = Math.max(previous.end, range.end)
    else out.push({ ...range })
    return out
  }, [] as { start: number; end: number }[])
  const parts: { text: string; marked: boolean }[] = []
  let cursor = 0
  for (const range of merged) {
    if (range.start > cursor) parts.push({ text: text.slice(cursor, range.start), marked: false })
    parts.push({ text: text.slice(range.start, range.end), marked: true })
    cursor = range.end
  }
  if (cursor < text.length) parts.push({ text: text.slice(cursor), marked: false })
  return parts.length ? parts : [{ text, marked: false }]
})

async function showHighlights(quotes: string[]) {
  highlights.value = quotes
  await nextTick()
  document.querySelector('.text mark')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

async function read(page = 1) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const response = await fetch('/member.php/api/v1/documents/' + props.item.id + '/open', {
      method: 'POST', cache: 'no-store', signal: controller.signal,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.token },
      body: JSON.stringify({
        page, reader_token: readerToken,
        password: password.value || undefined,
        legacy_password: legacyPassword.value || undefined,
      }),
    })
    if ([401, 403, 419].includes(response.status)) return emit('expired')
    if (response.status === 429) error.value = 'Please wait a minute before trying again.'
    else if (response.status === 422) {
      const result = await response.json()
      view.value = undefined
      readerToken = undefined
      needsLegacy.value = Boolean(result.errors?.legacy_password)
      error.value = result.message
      legacyPassword.value = ''
      if (!needsLegacy.value) password.value = ''
    }
    else if (!response.ok) error.value = 'This document could not be opened.'
    else {
      const result = await response.json()
      view.value = result
      readerToken = result.reader_token
      password.value = legacyPassword.value = ''
      needsLegacy.value = false
      modal.value?.scrollTo(0, 0)
    }
  } catch {
    error.value = 'Unable to reach the reader. Please try again.'
  } finally {
    busy.value = false
  }
}

function clear() {
  controller.abort()
  readerToken = undefined
  password.value = legacyPassword.value = ''
  view.value = undefined
}

onMounted(() => {
  modal.value?.showModal()
  if (props.googleAccount) void read()
})
onBeforeUnmount(clear)
</script>

<template>
  <dialog ref="modal" :class="{ reading: view }" aria-labelledby="reader-name" @close="emit('close')">
    <div class="toolbar">
      <h2 id="reader-name">{{ item.name }}</h2>
      <button type="button" @click="modal?.close()">{{ view ? 'Lock & close' : 'Cancel' }}</button>
    </div>
    <form v-if="!view && (!googleAccount || needsLegacy)" @submit.prevent="read()">
      <label v-if="!googleAccount">ReadMyPact account password
        <input v-model="password" type="password" autofocus autocomplete="current-password" required maxlength="256">
      </label>
      <label v-if="needsLegacy">Original file password
        <input v-model="legacyPassword" type="password" autocomplete="off" required maxlength="256">
      </label>
      <button :disabled="busy">{{ busy ? 'Opening…' : 'Open document' }}</button>
    </form>
    <p v-else-if="!view && busy" role="status">Opening…</p>
    <a v-else-if="!view" :href="'/member.php/api/v1/auth/google?document=' + item.id">Verify with Google</a>
    <p v-if="error" role="alert">{{ error }}</p>
    <article v-if="view" :aria-busy="busy">
      <DocumentReview v-if="/\.(pdf|docx?)$/i.test(item.name)" :id="item.id" :csrf="token" :reader-token="view.reader_token"
        :ai-available="view.ai_available" :busy="busy" @busy="reviewing = $event" @highlights="showHighlights" @view="reviewView = $event" />
      <div v-if="view.pages > 1 && reviewView === 'document'" class="pager">
        <button :disabled="busy || reviewing || view.page === 1" @click="read(view.page - 1)">Previous</button>
        <span aria-live="polite">{{ view.page }} / {{ view.pages }}</span>
        <button :disabled="busy || reviewing || view.page === view.pages" @click="read(view.page + 1)">Next</button>
      </div>
      <img v-if="view.image && reviewView === 'document'" :src="view.image" :alt="item.name + ', page ' + view.page">
      <div v-else-if="reviewView === 'document'" class="text"><template v-for="(part, index) in textParts" :key="index"><mark v-if="part.marked">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></div>
    </article>
  </dialog>
</template>

<style scoped>
dialog { width: min(94vw, 480px); max-height: 92dvh; overflow-y: auto; padding: 0; color: var(--ink); border: 0; border-radius: 16px; text-align: left; overscroll-behavior: contain }
dialog::backdrop { background: #06162dd1; backdrop-filter: blur(4px) }
.reading { width: min(96vw, 1120px) }
.toolbar, .pager { display: flex; gap: 14px; align-items: center; justify-content: space-between; padding: 16px 22px; background: white; border-bottom: 1px solid var(--line) }
.toolbar { position: sticky; top: 0; z-index: 2; min-height: 76px; box-shadow: 0 2px 8px #091b310d }
.toolbar h2 { min-width: 0; font-size: 20px; line-height: 1.35; letter-spacing: normal; overflow-wrap: anywhere }
button { color: var(--teal); font-weight: 650; flex: none }
.toolbar button, .pager button { min-height: 48px; padding: 10px 14px; border: 1px solid #cbd9df; border-radius: 9px; background: white }
button:disabled { opacity: .5 }
form { padding: 22px; font-weight: 600 }
input { display: block; width: 100%; margin: 8px 0 18px; padding: 10px; font: inherit; border: 1px solid #bbc9d7; border-radius: 8px }
form button { background: var(--mint); color: var(--navy); padding: 12px; justify-content: center; width: 100%; border-radius: 8px }
a, [role="status"] { display: block; padding: 18px; color: var(--teal) }
[role="alert"] { color: #ae2935; padding: 12px 22px }
img { display: block; max-width: 100%; margin: auto }
.text { white-space: pre-wrap; overflow-wrap: anywhere; padding: clamp(22px, 5vw, 56px); font: 20px/1.8 var(--serif) }
mark { background: #fff09b; color: inherit; border-radius: 2px; box-shadow: 0 0 0 2px #fff09b }
@media (max-width: 600px) {
  .toolbar { gap: 10px; padding: 12px 14px }
  .toolbar h2 { font-size: 17px }
  .toolbar button { min-height: 48px; padding: 8px 10px; font-size: 14px }
  .pager { padding: 12px 14px }
}
</style>

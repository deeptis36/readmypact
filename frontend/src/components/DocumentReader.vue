<script setup lang="ts">
import DocumentReview from './DocumentReview.vue'
import { onBeforeUnmount, onMounted, ref } from 'vue'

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
const view = ref<{ reader_token: string; ai_available: boolean; page: number; pages: number; image?: string; text?: string }>()
const controller = new AbortController()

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
        :ai-available="view.ai_available" :busy="busy" @busy="reviewing = $event" />
      <div v-if="view.pages > 1" class="pager">
        <button :disabled="busy || reviewing || view.page === 1" @click="read(view.page - 1)">Previous</button>
        <span aria-live="polite">{{ view.page }} / {{ view.pages }}</span>
        <button :disabled="busy || reviewing || view.page === view.pages" @click="read(view.page + 1)">Next</button>
      </div>
      <img v-if="view.image" :src="view.image" :alt="item.name + ', page ' + view.page">
      <div v-else class="text">{{ view.text }}</div>
    </article>
  </dialog>
</template>

<style scoped>
dialog { width: min(94vw, 440px); max-height: 92dvh; padding: 0; color: var(--ink); border: 0; border-radius: 16px; text-align: left }
dialog::backdrop { background: #06162dd1; backdrop-filter: blur(4px) }
.reading { width: min(96vw, 980px) }
.toolbar, .pager { display: flex; gap: 14px; align-items: center; justify-content: space-between; padding: 16px 22px; background: white; border-bottom: 1px solid var(--line) }
.toolbar { position: sticky; top: 0 }
h2 { font-size: 18px; letter-spacing: normal; overflow-wrap: anywhere }
button { color: var(--teal); font-weight: 650; flex: none }
button:disabled { opacity: .5 }
form { padding: 22px; font-weight: 600 }
input { display: block; width: 100%; margin: 8px 0 18px; padding: 10px; font: inherit; border: 1px solid #bbc9d7; border-radius: 8px }
form button { background: var(--mint); color: var(--navy); padding: 12px; justify-content: center; width: 100%; border-radius: 8px }
a, [role="status"] { display: block; padding: 18px; color: var(--teal) }
[role="alert"] { color: #ae2935; padding: 12px 22px }
img { display: block; max-width: 100%; margin: auto }
.text { white-space: pre-wrap; overflow-wrap: anywhere; padding: clamp(22px, 6vw, 70px); font: 18px/1.7 var(--serif) }
</style>

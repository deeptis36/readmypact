<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import DocumentReader from './DocumentReader.vue'
import DocumentSidebar, { type DocumentItem } from './DocumentSidebar.vue'

const loading = ref(true)
const documents = ref<DocumentItem[]>([])
const selectedDocument = ref<DocumentItem>()
const googleAccount = ref(false)
const listError = ref(false)

const api = '/member.php/api/v1/'
const login = new URL('/?auth=login', import.meta.env.VITE_FRONTEND_URL || 'http://readmypact.local/')
const limits = ref<{ pdfMb: number; otherMb: number; photosPerDay: number | null }>({
  pdfMb: 5, otherMb: 2, photosPerDay: 1,
})
const formats = computed(() => {
  const { pdfMb, otherMb, photosPerDay } = limits.value
  const daily = photosPerDay === null ? '' : ' · 1 photo/day (IST)'
  return `PDF ${pdfMb} MB · DOC/DOCX & JPG/PNG/WebP ${otherMb} MB · 20 MP max${daily}`
})
const accept = '.pdf,.doc,.docx,.jpg,.jpeg,.png,.webp'
const name = ref('')
const file = ref<File>()
const picker = ref<HTMLInputElement>()
const busy = ref(false)
const dragging = ref(false)
const error = ref('')
const uploaded = ref('')
let token = ''

function lock() {
  selectedDocument.value = undefined
}

function expired() {
  lock()
  location.replace(login)
}

async function loadDocuments() {
  loading.value = true
  listError.value = false
  try {
    const response = await fetch(api + 'documents', { headers: { Accept: 'application/json' }, cache: 'no-store' })
    if ([401, 403, 419].includes(response.status)) return expired()
    if (!response.ok) throw new Error()
    const data = await response.json()
    documents.value = data.documents
    limits.value = data.limits
  } catch {
    listError.value = true
  } finally {
    loading.value = false
  }
}

async function session() {
  if (login.origin !== location.origin) return location.replace(login)
  error.value = ''
  try {
    const response = await fetch(api + 'auth/session', { headers: { Accept: 'application/json' }, cache: 'no-store' })
    if (!response.ok) throw new Error()
    const data = await response.json()
    if (!data.user) return location.replace(login)
    token = data.token
    name.value = data.user.name
    googleAccount.value = data.googleAccount
    await loadDocuments()
    const params = new URLSearchParams(location.search)
    if (googleAccount.value && (params.has('open') || params.has('verification'))) {
      history.replaceState(null, '', '/upload')
      selectedDocument.value = documents.value.find(item => item.id === params.get('open'))
      if (!selectedDocument.value) error.value = 'Google verification failed. Try opening the document again.'
    }
  } catch {
    error.value = 'We couldn’t check your session. Please try again.'
  }
}

function openDocument(item: DocumentItem) {
  if (googleAccount.value) {
    location.assign(api + 'auth/google?document=' + item.id)
  } else {
    selectedDocument.value = item
  }
}

function select(files?: FileList | null) {
  dragging.value = false
  if (busy.value || !files?.length) return
  lock()
  error.value = uploaded.value = ''
  file.value = undefined
  const selected = files[0]!
  const extension = selected.name.match(/\.[^.]+$/)?.[0].toLowerCase()
  const maxMb = extension === '.pdf' ? limits.value.pdfMb : limits.value.otherMb
  if (files.length !== 1) error.value = 'Choose one document at a time.'
  else if (!extension || !accept.split(',').includes(extension)) error.value = 'Choose a PDF, Word, JPEG, PNG or WebP file.'
  else if (!selected.size) error.value = 'This file is empty. Choose another document.'
  else if (selected.size > maxMb * 1024 * 1024) error.value = `Choose a file up to ${maxMb} MB.`
  else file.value = selected
  if (picker.value) picker.value.value = ''
}

async function send(action: 'documents' | 'auth/logout') {
  if (busy.value || (action === 'documents' && !file.value)) return
  busy.value = true
  error.value = ''
  const data = new FormData()
  if (action === 'documents' && file.value) {
    data.append('document', file.value)
  }
  lock()
  try {
    const response = await fetch(api + action, {
      method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
    })
    if ([401, 403, 419].includes(response.status)) return expired()
    if (response.status === 422) {
      error.value = (await response.json()).message
    } else if (response.status === 413) error.value = 'PDFs can be up to 5 MB, images and Word files up to 2 MB.'
    else if (response.status === 429) error.value = 'Please wait a minute before trying again.'
    else if (!response.ok) throw new Error()
    else if (action === 'auth/logout') location.replace('/')
    else {
      const item: DocumentItem = await response.json()
      uploaded.value = item.name
      documents.value.unshift(item)
      file.value = undefined
    }
  } catch {
    error.value = 'Request failed. Check your connection and try again.'
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  window.addEventListener('pagehide', lock)
  void session()
})
onBeforeUnmount(() => window.removeEventListener('pagehide', lock))
</script>

<template>
  <div class="workspace">
    <header>
      <div class="wrap bar">
        <a class="brand" href="/"><img src="/favicon.svg?v=2" alt="">ReadMyPact</a>
        <div v-if="name" class="member">
          <span>{{ name }}</span>
          <button :disabled="busy" @click="send('auth/logout')">Log out</button>
        </div>
      </div>
    </header>
    <div class="layout" :class="{ authenticated: name }">
      <DocumentSidebar v-if="name" :documents="documents" :loading="loading" :failed="listError" :busy="busy"
        @retry="loadDocuments" @open="openDocument" />
      <main>
        <template v-if="name">
          <form class="upload-bar" aria-labelledby="upload-title" @submit.prevent="send('documents')"
            @dragover.prevent="dragging = true" @dragleave="dragging = false"
            @drop.prevent="select($event.dataTransfer?.files)">
            <div class="title">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M3 15v4a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4"/></svg>
              <div>
                <h1 id="upload-title">Upload document</h1>
                <p id="formats">{{ formats }}</p>
              </div>
            </div>
            <button type="button" class="info" popovertarget="limits" aria-label="Supported file types and limits">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-9v.5"/></svg>
            </button>
            <p popover id="limits">{{ formats }}</p>
            <input ref="picker" type="file" :accept="accept" hidden @change="select(picker?.files)">
            <div class="drop" :class="{ dragging }">
              <button type="button" class="browse" :disabled="busy" aria-describedby="formats"
                :title="file?.name" @click="picker?.click()">
                <span v-if="file" class="filename">{{ file.name }}</span>
                <template v-else>
                  <span class="hint">Drop a file here or</span>
                  <span class="link">Browse files</span>
                </template>
              </button>
              <button v-if="file" type="button" class="clear" aria-label="Remove selected file" :disabled="busy" @click="file = undefined; error = ''">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
              </button>
            </div>
            <button class="upload" :disabled="!file || busy || loading">
              <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/></svg>
              {{ busy && file ? 'Uploading…' : 'Read & save' }}
            </button>
            <p v-if="error" role="alert">{{ error }}</p>
            <p v-else-if="uploaded" role="status">{{ uploaded }} was encrypted and saved.</p>
          </form>
          <DocumentReader v-if="selectedDocument" :item="selectedDocument" :google-account="googleAccount" :token="token" @close="selectedDocument = undefined" @expired="expired" />
        </template>
        <template v-else-if="error">
          <p role="alert">{{ error }}</p>
          <button class="upload" @click="session">Try again</button>
        </template>
        <p v-else role="status">Checking your session…</p>
      </main>
    </div>
  </div>
</template>

<style scoped>
.workspace { min-height: 100dvh; background: #f2f7fa; color: var(--ink) }
header .bar { width: 100%; min-height: 64px; padding: 10px 24px }
.member { display: flex; align-items: center; gap: 24px }
.member span { max-width: 36vw; white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
.member button { color: var(--mint); font-weight: 600 }
.layout { min-height: calc(100dvh - 65px) }
.authenticated { display: grid; grid-template-columns: clamp(282px, 26vw, 370px) minmax(0, 1fr) }
main { min-width: 0; container-type: inline-size }
main > p, main > button { margin: 16px 24px }
.upload-bar {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 8px 20px;
  padding: 16px 24px;
  background: white;
  border-bottom: 1px solid var(--line);
}
.info { display: none; color: var(--teal); padding: 6px }
#limits { max-width: min(90vw, 320px); margin: auto; padding: 18px; font-size: 14px; border: 1px solid var(--line); border-radius: 10px; color: var(--ink); box-shadow: 0 12px 40px #091b3126 }
.title { display: flex; align-items: center; gap: 12px; max-width: 480px }
.title svg { width: 40px; padding: 9px; border-radius: 10px; color: var(--teal); background: #e0faf4 }
h1 { margin: 0 0 4px; font-size: 18px; letter-spacing: -.03em; line-height: 1.25 }
#formats { color: var(--body); font-size: 12px; line-height: 1.4 }
.drop, .upload { display: flex; min-width: 0; align-items: center; height: 44px; border-radius: 9px; font-size: 14px }
.drop { border: 1px dashed #78b4ac; background: #f7fcfb }
.drop:hover, .drop.dragging { border-color: var(--teal); background: #dffaf4 }
.browse { justify-content: center; min-width: 0; flex: 1; height: 100%; padding-inline: 12px; gap: 5px; color: var(--body) }
.filename { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ink); font-weight: 600 }
.link { color: var(--teal); text-decoration: underline; text-underline-offset: 3px; font-weight: 650 }
.clear { padding: 10px; color: var(--teal) }
.upload { justify-content: center; gap: 7px; padding-inline: 18px; font-weight: 700; background: var(--mint); color: var(--navy) }
.upload svg { width: 17px }
.upload:hover:not(:disabled) { background: #46e1c4 }
button:disabled { opacity: .55; cursor: default }
form [role] { grid-column: 1 / -1; font-size: 14px; overflow-wrap: anywhere; color: var(--teal) }
form [role="alert"] { color: #ae2935 }
@container (max-width: 920px) {
  .upload-bar { gap: 6px 12px; padding: 12px 16px }
  .title { max-width: 300px }
  .title svg, .hint { display: none }
  .upload { padding-inline: 12px }
}
@container (max-width: 650px) {
  .upload-bar { padding: 10px 12px; column-gap: 6px }
  .title { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%) }
  .info { display: flex }
  .upload, .drop { font-size: 13px; height: 40px }
  .upload svg { display: none }
  .browse { padding-inline: 6px }
}
@media (max-width: 800px) {
  .authenticated { display: block }
  header .bar { padding-inline: 5% }
}
@media (max-width: 650px) { .member span { display: none } }
</style>

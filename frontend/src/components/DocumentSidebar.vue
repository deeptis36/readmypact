<script setup lang="ts">
import { computed, ref, watch } from 'vue'

export type DocumentItem = { id: string; name: string; created_at: string | null }

const props = defineProps<{ documents: DocumentItem[]; busy: boolean; failed: boolean; loading: boolean }>()
defineEmits<{ open: [item: DocumentItem]; retry: [] }>()

const day = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const time = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' })
const expanded = ref('')
const mobileOpen = ref(false)
const panel = ref<HTMLElement>()

// The API orders uploads newest first. Map keeps the same order for local calendar days.
const groups = computed(() => {
  const dates = new Map<string, { item: DocumentItem; time: string }[]>()
  for (const item of props.documents) {
    const date = item.created_at ? new Date(item.created_at) : null
    const label = date ? day.format(date) : 'Date unavailable'
    if (!dates.has(label)) dates.set(label, [])
    dates.get(label)!.push({ item, time: date ? time.format(date) : '' })
  }
  return [...dates].map(([label, files]) => ({ label, files }))
})

watch(() => props.documents[0]?.id, () => {
  expanded.value = groups.value[0]?.label ?? ''
  if (panel.value) panel.value.scrollTop = 0
}, { immediate: true })
</script>

<template>
  <aside aria-label="Saved documents">
    <div class="heading">
      <h2>Saved documents</h2>
      <span class="total">{{ documents.length }}</span>
      <button class="toggle" :aria-expanded="mobileOpen" aria-controls="document-list" @click="mobileOpen = !mobileOpen">
        {{ mobileOpen ? 'Hide' : 'Show' }}
      </button>
    </div>
    <div id="document-list" ref="panel" :class="{ visible: mobileOpen }">
      <p v-if="loading" role="status">Loading documents…</p>
      <p v-else-if="failed" role="alert">Couldn’t load documents. <button class="retry" @click="$emit('retry')">Try again</button></p>
      <p v-else-if="!documents.length">Your saved files will appear here by upload date.</p>
      <section v-for="(group, index) in groups" :key="group.label">
        <h3>
          <button class="date" :aria-expanded="expanded === group.label" :aria-controls="'files-' + index"
            @click="expanded = expanded === group.label ? '' : group.label">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18"/></svg>
            {{ group.label }}
            <span class="count">{{ group.files.length }}</span>
            <svg class="chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
          </button>
        </h3>
        <div :id="'files-' + index" v-show="expanded === group.label">
          <button v-for="{ item, time: stamp } in group.files" :key="item.id" class="file" :disabled="busy"
            aria-haspopup="dialog" :aria-label="'Open ' + item.name + ' ' + stamp" @click="$emit('open', item)">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H5v20h14V7l-5-5Zm0 0v6h5M8 12h8m-8 4h6"/></svg>
            <span>{{ item.name }}<time v-if="item.created_at" :datetime="item.created_at">{{ stamp }}</time></span>
            <svg class="arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
          </button>
        </div>
      </section>
      <small v-if="documents.length">Word documents open as text. PDFs preserve page layout and graphics.</small>
    </div>
  </aside>
</template>

<style scoped>
aside { background: white; color: var(--ink); border-right: 1px solid var(--line); min-width: 0; text-align: left }
.heading { display: flex; align-items: center; gap: 12px; padding: 26px 22px 18px }
h2 { font-size: 21px; letter-spacing: -.04em }
.total, .count { font-size: 13px; font-weight: 650; background: #e1f8f3; color: var(--teal); padding: 2px 9px; border-radius: 20px }
.toggle { display: none }
#document-list { max-height: calc(100dvh - 165px); overflow-y: auto; padding: 0 14px 18px }
section + section { margin-top: 6px }
.date, .file { width: 100%; text-align: left; gap: 10px; border-radius: 9px; padding: 12px }
.date { font-size: 15px; font-weight: 650; background: #f2f6fa }
.date[aria-expanded=true] { color: var(--teal); background: #e6f9f5 }
.count { margin-left: auto; background: white; color: var(--body) }
.chevron, .arrow { width: 16px }
.date[aria-expanded=true] .chevron { transform: rotate(180deg) }
.file { font-size: 14px; font-weight: 600; line-height: 1.4; overflow-wrap: anywhere; margin: 4px 0 }
.file svg { color: var(--teal) }
.file .arrow { margin-left: auto; color: var(--body) }
.file:hover, .date:hover { background: #eef6f8 }
.file:disabled { opacity: .6 }
time, small, p { display: block; font-size: 13px; font-weight: 400; color: var(--body) }
time { margin-top: 5px }
small, p { padding: 14px 10px }
.retry, .toggle { color: var(--teal); font-weight: 650 }
.retry { display: inline }
@media (max-width: 800px) {
  aside { border: 0 }
  .heading { padding: 14px 5% }
  h2 { font-size: 18px }
  .toggle { display: flex; margin-left: auto; padding: 4px 0 }
  #document-list { max-height: 50dvh }
  #document-list:not(.visible) { display: none }
}
</style>

<script setup lang="ts">
import { ref } from 'vue'

const query = ref('')
</script>

<template>
  <section aria-label="Ask a question about this document">
    <p>Read the document using the page controls below. Have a question about something in it?</p>
    <label class="query-label" for="document-question">Your question</label>
    <textarea id="document-question" v-model="query" rows="3" placeholder="Write your question about this document"></textarea>
    <small>Your question stays here; no expert review is run automatically.</small>
  </section>
</template>

<style scoped>
section { background: #eff8f7; padding: 12px 20px; line-height: 1.5 }
p { margin: 0 0 8px }
.query-label { display: block; font-weight: 650 }
textarea { display: block; width: 100%; margin-top: 5px; padding: 10px; font: inherit; border: 1px solid #bbc9d7; border-radius: 8px; resize: vertical }
small { display: block; color: #425870; margin-top: 5px }
</style>

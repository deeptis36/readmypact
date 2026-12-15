<script setup>
import { onMounted, ref } from 'vue';
import { Activity, RefreshCw } from '@lucide/vue';

const checking = ref(false);
const online = ref(false);
const latency = ref(null);
const checked = ref('');

async function check() {
    checking.value = true;
    const start = performance.now();
    try {
        const response = await fetch('/up', { cache: 'no-store', signal: AbortSignal.timeout(10000) });
        online.value = response.ok;
        latency.value = Math.round(performance.now() - start) + ' ms';
    } catch {
        online.value = false;
        latency.value = '—';
    } finally {
        checked.value = new Date().toLocaleTimeString();
        checking.value = false;
    }
}

onMounted(check);
</script>

<template>
    <section class="panel p-6">
        <div class="flex items-center justify-between gap-2">
            <h2>Admin server</h2>
            <button aria-label="Check again" title="Check again" class="rounded-lg border border-slate-200 p-2 hover:bg-slate-50"
                :disabled="checking" @click="check"><RefreshCw class="size-4" :class="{ 'animate-spin': checking }" /></button>
        </div>
        <p role="status" class="my-5 flex items-center gap-2 rounded-lg px-4 py-3 text-sm font-semibold"
            :class="online || checking ? 'bg-teal-50 text-teal-800' : 'bg-rose-50 text-rose-800'">
            <Activity class="size-5" />{{ checking ? 'Checking…' : online ? 'Online' : 'Unavailable' }}
        </p>
        <dl class="grid grid-cols-[1fr_auto] gap-3 text-sm">
            <dt class="text-slate-500">Response time</dt><dd class="text-right font-medium">{{ latency }}</dd>
            <dt class="text-slate-500">Last checked</dt><dd class="text-right font-medium">{{ checked }}</dd>
        </dl>
    </section>
</template>

<script setup>
import { ArrowRight, CalendarDays, ShieldCheck, UserPlus, Users } from '@lucide/vue';
import HealthCard from '../components/dashboard/HealthCard.vue';
import UserTable from '../components/users/UserTable.vue';
import { useAccounts } from '../composables/useAccounts';

const { data, failed, retry } = useAccounts('/api/v1/overview');
const today = new Date().toLocaleDateString('en-GB', { dateStyle: 'full' });
const metrics = [
    { key: 'total', title: 'Total users', icon: Users, color: 'bg-teal-50 text-teal-700' },
    { key: 'superusers', title: 'Superusers', icon: ShieldCheck, color: 'bg-indigo-50 text-indigo-600' },
    { key: 'newUsers', title: 'New users · 30 days', icon: UserPlus, color: 'bg-amber-50 text-amber-700' },
];
</script>

<template>
    <section class="relative isolate overflow-hidden rounded-2xl bg-navy px-7 py-9 text-white sm:px-9">
        <svg class="absolute inset-y-0 right-0 -z-10 h-full opacity-50 sm:opacity-100" viewBox="0 0 500 160" fill="none" aria-hidden="true">
            <path v-for="i in 20" :key="i" d="M0 220Q140 -50 290 90T540 -55"
                :transform="'translate(0 '+ (i * 6 - 75) +')'" stroke="#65ebd1" opacity=".2"/>
            <g class="hidden sm:block" transform="rotate(12 360 85)">
                <rect x="319" y="31" width="87" height="112" rx="9" fill="#188e88"/>
                <rect x="306" y="21" width="87" height="112" rx="9" fill="#e9fffa"/>
                <path d="M322 42h23M322 57h54M322 69h44M322 81h52M322 96h24" stroke="#87cfc5" stroke-width="5" stroke-linecap="round"/>
                <circle cx="386" cy="111" r="25" fill="#65ebd1" stroke="#091c33" stroke-width="4"/>
                <path d="m375 111 8 8 15-17" stroke="#091c33" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
            </g>
        </svg>
        <h1>Dashboard</h1>
        <p class="mt-3 flex items-center gap-2 text-sm text-teal-100"><CalendarDays class="size-4" />{{ today }}</p>
    </section>
    <div v-if="failed" role="alert">Unable to load users. <button class="action" @click="retry">Retry</button></div>
    <div v-else class="grid gap-4 md:grid-cols-3">
        <div v-for="metric in metrics" :key="metric.key" class="panel flex items-center gap-4 p-5">
            <span class="grid size-12 shrink-0 place-items-center rounded-xl" :class="metric.color"><component :is="metric.icon" /></span>
            <div>
                <p class="text-sm font-medium text-slate-500">{{ metric.title }}</p>
                <p class="mt-1 text-3xl font-semibold">{{ data?.[metric.key] ?? '—' }}</p>
            </div>
        </div>
    </div>
    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(310px,1fr)]">
        <section v-if="!failed" class="panel min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 p-6">
                <h2>Recent users</h2>
                <RouterLink to="/users" class="flex items-center gap-1 text-sm font-semibold text-teal-700 hover:underline">
                    View all <ArrowRight class="size-4" />
                </RouterLink>
            </div>
            <UserTable v-if="data" :users="data.recent" />
            <p v-else class="p-6" role="status">Loading…</p>
        </section>
        <HealthCard />
    </div>
</template>

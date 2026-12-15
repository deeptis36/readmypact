<script setup>
import { ref } from 'vue';
import { Search } from '@lucide/vue';
import UserTable from '../components/users/UserTable.vue';
import { useAccounts } from '../composables/useAccounts';

const input = ref('');
const search = ref('');
const page = ref(1);
const { data, failed, retry } = useAccounts(() => '/api/v1/users?' + new URLSearchParams({
    search: search.value, page: page.value,
}));

function filter(value) {
    page.value = 1;
    input.value = search.value = value.trim();
}
</script>

<template>
    <h1>Users</h1>
    <section class="panel overflow-hidden">
        <form class="flex flex-wrap items-center gap-3 p-5" role="search" @submit.prevent="filter(input)">
            <input v-model="input" type="search" aria-label="Name or email" placeholder="Name or email" maxlength="255"
                class="min-w-0 flex-auto rounded-lg border border-slate-300 px-4 py-2 text-base sm:max-w-sm">
            <button class="action"><Search class="size-4" />Search</button>
            <button v-if="search" type="button" class="text-sm text-teal-800" @click="filter('')">Clear</button>
        </form>
        <div v-if="failed" class="p-5" role="alert">Unable to load users. <button class="action" @click="retry">Retry</button></div>
        <template v-else-if="data">
            <UserTable :users="data.users" :roles="data.canManageRoles ? data.roles : null" :can-manage-passwords="data.canManageRoles" />
            <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 p-5 text-sm">
                <span class="mr-auto">{{ data.total }} {{ data.total === 1 ? 'user' : 'users' }}</span>
                <template v-if="data.lastPage > 1">
                    <button class="action" :disabled="page === 1" @click="page--">Previous</button>
                    {{ page }} / {{ data.lastPage }}
                    <button class="action" :disabled="page >= data.lastPage" @click="page++">Next</button>
                </template>
            </div>
        </template>
        <p v-else class="p-5" role="status">Loading…</p>
    </section>
</template>

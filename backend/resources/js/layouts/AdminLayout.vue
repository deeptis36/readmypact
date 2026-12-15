<script setup>
import { provide, reactive, ref } from 'vue';
import { ChevronRight, Menu, PanelLeft } from '@lucide/vue';
import Sidebar from '../components/navigation/Sidebar.vue';
import Avatar from '../components/users/Avatar.vue';

const props = defineProps({ userId: String, name: String, email: String, token: String, logout: String });
const profile = reactive({ id: Number(props.userId), name: props.name, email: props.email });
provide('profile', profile);
provide('csrfToken', props.token);
const drawer = ref(null);
const collapsed = ref(false);
</script>

<template>
    <aside v-show="!collapsed" class="fixed inset-y-0 left-0 hidden w-64 lg:block">
        <Sidebar :logout="logout" :token="token" />
    </aside>
    <dialog ref="drawer" aria-label="Navigation" class="m-0 h-dvh max-h-none w-72 backdrop:bg-navy/60"
        @click.self="drawer.close()">
        <Sidebar :logout="logout" :token="token" @close="drawer.close()" />
    </dialog>
    <div :class="{ 'lg:pl-64': !collapsed }">
        <header class="flex h-19 items-center gap-4 border-b border-slate-200 bg-white px-5 sm:px-9">
            <button class="lg:hidden" aria-label="Open menu" @click="drawer.showModal()"><Menu /></button>
            <button class="hidden lg:block" aria-label="Toggle sidebar" :aria-expanded="!collapsed"
                @click="collapsed = !collapsed"><PanelLeft class="size-5" /></button>
            <div class="flex items-center gap-3 text-sm font-medium">
                <span class="hidden text-slate-500 sm:block">Admin</span>
                <ChevronRight class="hidden size-4 text-slate-400 sm:block" />
                {{ $route.name }}
            </div>
            <RouterLink to="/profile" aria-label="Edit my profile" title="Edit my profile"
                class="ml-auto flex min-w-0 items-center gap-3 rounded-lg p-1.5 hover:bg-slate-100">
                <Avatar :name="profile.name" />
                <div class="hidden min-w-0 sm:block">
                    <p class="max-w-52 truncate text-sm font-semibold">{{ profile.name }}</p>
                    <p class="text-xs text-slate-500">Superuser</p>
                </div>
            </RouterLink>
        </header>
        <main class="mx-auto grid max-w-[1440px] min-w-0 grid-cols-1 gap-6 p-5 sm:p-9">
            <RouterView />
        </main>
    </div>
</template>

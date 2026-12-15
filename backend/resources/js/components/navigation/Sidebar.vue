<script setup>
import { Activity, ArrowUpRight, Globe, LayoutDashboard, LogOut, Users, X } from '@lucide/vue';

defineProps({ token: String, logout: String });
defineEmits(['close']);

const links = [
    { name: 'Dashboard', icon: LayoutDashboard },
    { name: 'Users', icon: Users },
    { name: 'System status', icon: Activity },
];
</script>

<template>
    <div class="flex h-full flex-col overflow-y-auto bg-navy px-4 py-6 text-slate-300">
        <div class="flex items-center gap-2 px-3 text-xl font-bold tracking-tight text-white">
            <img src="/favicon.svg" alt="" class="size-9"> ReadMyPact
            <button class="ml-auto lg:hidden" aria-label="Close menu" @click="$emit('close')"><X /></button>
        </div>
        <p class="mt-12 mb-3 px-4 text-[11px] font-semibold tracking-[0.16em] text-slate-400 uppercase">Workspace</p>
        <nav aria-label="Admin" class="grid gap-2">
            <RouterLink v-for="link in links" :key="link.name" :to="{ name: link.name }" @click="$emit('close')"
                class="nav-link aria-[current=page]:bg-mint aria-[current=page]:text-navy">
                <component :is="link.icon" />{{ link.name }}
            </RouterLink>
        </nav>
        <div class="mt-auto pt-10">
            <a href="http://readmypact.local/" target="_blank" rel="noopener" class="nav-link">
                <Globe />Public website<ArrowUpRight class="ml-auto" />
            </a>
            <form :action="logout" method="post" class="mt-3 border-t border-white/10 pt-3">
                <input type="hidden" name="_token" :value="token">
                <button class="nav-link w-full"><LogOut />Sign out</button>
            </form>
        </div>
    </div>
</template>

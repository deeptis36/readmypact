<script setup>
import AuthLayout from '../../layouts/AuthLayout.vue';
import { ref } from 'vue';

defineProps({ action: String, token: String, email: String, error: String });
const visible = ref(false);
</script>

<template>
    <AuthLayout>
        <form method="post" :action="action" class="grid gap-6 rounded-2xl bg-white p-6 shadow-2xl sm:p-10">
            <input type="hidden" name="_token" :value="token">
            <h1 class="text-3xl font-semibold tracking-tight">Admin sign in</h1>
            <p v-if="error" role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800">{{ error }}</p>
            <label class="grid gap-2 text-sm font-semibold">
                Email address
                <input name="email" type="email" autocomplete="username" :value="email" required maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-4 py-3 text-base font-normal focus:outline-teal-700">
            </label>
            <div class="grid gap-2">
                <label for="password" class="text-sm font-semibold">Password</label>
                <div class="relative">
                    <input id="password" name="password" :type="visible ? 'text' : 'password'" required autocomplete="current-password"
                        class="w-full rounded-lg border border-slate-300 py-3 pr-20 pl-4 focus:outline-teal-700">
                    <button type="button" class="absolute inset-y-0 right-0 cursor-pointer px-4 text-sm font-semibold text-teal-800"
                        :aria-label="visible ? 'Hide password' : 'Show password'" @click="visible = !visible">
                        {{ visible ? 'Hide' : 'Show' }}
                    </button>
                </div>
            </div>
            <button class="cursor-pointer rounded-lg bg-[#65ebd1] py-3.5 font-semibold hover:bg-teal-300">Sign in →</button>
        </form>
    </AuthLayout>
</template>

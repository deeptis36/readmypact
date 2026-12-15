<script setup>
import { inject, ref } from 'vue';
import { KeyRound, LockKeyhole, UserRound } from '@lucide/vue';

const profile = inject('profile');
const token = inject('csrfToken');
const name = ref(profile.name);
const busy = ref('');
const feedback = ref({});
const fields = [
    { key: 'current_password', label: 'Current password', autocomplete: 'current-password' },
    { key: 'password', label: 'New password', autocomplete: 'new-password' },
    { key: 'password_confirmation', label: 'Confirm new password', autocomplete: 'new-password' },
];

async function save(event, section) {
    if (busy.value) return;
    const form = event.currentTarget;
    const password = section === 'password';
    busy.value = section;
    feedback.value = {};
    try {
        const response = await fetch(password ? '/api/v1/profile/password' : '/api/v1/profile', {
            method: password ? 'PUT' : 'PATCH',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify(Object.fromEntries(new FormData(form))),
        });
        if ([401, 419].includes(response.status)) {
            window.location.reload();
            return;
        }
        if (!response.ok) {
            let message = 'Unable to save changes. Please try again.';
            if (response.status === 422) message = Object.values((await response.json()).errors).flat().join(' ');
            if (response.status === 429) message = 'Too many attempts. Try again in a minute.';
            feedback.value = { section, message, error: true };
            return;
        }
        if (password) {
            form.reset();
        } else {
            profile.name = name.value = (await response.json()).name;
        }
        feedback.value = { section, message: password ? 'Password changed.' : 'Name updated.' };
    } catch {
        feedback.value = { section, message: 'Could not confirm the update. Check your connection.', error: true };
    } finally {
        busy.value = '';
    }
}
</script>

<template>
    <h1>My profile</h1>
    <div class="grid items-start gap-6 xl:grid-cols-2">
        <form class="panel" @submit.prevent="save($event, 'name')">
            <fieldset :disabled="!!busy" class="grid min-w-0 gap-5 p-6">
                <h2 class="flex items-center gap-3"><UserRound class="text-teal-700" />Account details</h2>
                <label>Name
                    <input v-model="name" name="name" autocomplete="name" required maxlength="255">
                </label>
                <label>
                    <span class="flex items-center gap-2">Email address <LockKeyhole class="size-4" /></span>
                    <input :value="profile.email" type="email" readonly class="bg-slate-50 text-slate-500">
                    <span class="text-xs font-normal text-slate-500">Your sign-in email cannot be changed.</span>
                </label>
                <button :disabled="!name.trim() || name.trim() === profile.name">{{ busy === 'name' ? 'Saving…' : 'Save name' }}</button>
                <p v-if="feedback.section === 'name'" role="status" :class="feedback.error ? 'text-rose-700' : 'text-teal-800'">{{ feedback.message }}</p>
            </fieldset>
        </form>
        <form class="panel" @submit.prevent="save($event, 'password')">
            <fieldset :disabled="!!busy" class="grid min-w-0 gap-5 p-6">
                <h2 class="flex items-center gap-3"><KeyRound class="text-teal-700" />Change password</h2>
                <input type="text" :value="profile.email" autocomplete="username" hidden readonly>
                <label v-for="field in fields" :key="field.key">{{ field.label }}
                    <input type="password" :name="field.key" :autocomplete="field.autocomplete" required
                        :minlength="field.key === 'current_password' ? undefined : 12">
                    <span v-if="field.key === 'password'" class="text-xs font-normal text-slate-500">Use at least 12 characters.</span>
                </label>
                <button>{{ busy === 'password' ? 'Saving…' : 'Change password' }}</button>
                <p v-if="feedback.section === 'password'" role="status" :class="feedback.error ? 'text-rose-700' : 'text-teal-800'">{{ feedback.message }}</p>
            </fieldset>
        </form>
    </div>
</template>

<style scoped>
@reference "../../css/app.css";
label { @apply grid min-w-0 gap-2 text-sm font-semibold; }
input { @apply w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base font-normal; }
button { @apply justify-self-start rounded-lg bg-navy px-5 py-3 text-sm font-semibold text-white enabled:hover:bg-teal-800; }
</style>

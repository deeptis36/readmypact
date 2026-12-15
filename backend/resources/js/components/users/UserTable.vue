<script setup>
import { inject, reactive, ref } from 'vue';
import { KeyRound, Pencil } from '@lucide/vue';
import Avatar from './Avatar.vue';

defineProps({ users: Array, roles: Array, canManagePasswords: Boolean });
function roleLabel(role) {
    return role === 'corporate' ? 'Corporate / Firm' : role.charAt(0).toUpperCase() + role.slice(1);
}
const token = inject('csrfToken');
const saving = ref(false);
const message = ref('');
const passwordUserId = ref(null);
const passwords = reactive({});
function togglePasswordForm(user) {
    if (passwordUserId.value === user.id) {
        passwordUserId.value = null;
        return;
    }
    passwords[user.id] ??= { password: '', confirmation: '' };
    passwordUserId.value = user.id;
}

async function changeRole(user, event) {
    const select = event.target;
    const role = select.value;
    select.value = user.role;
    if (!window.confirm('Change ' + user.email + ' to ' + roleLabel(role) + '?')) return;
    saving.value = true;
    message.value = '';
    try {
        const response = await fetch('/api/v1/users/' + user.id + '/role', {
            method: 'PATCH',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ role }),
        });
        if (!response.ok) {
            message.value = response.status === 422 ? (await response.json()).message : 'Unable to change role. Refresh and try again.';
            return;
        }
        user.role = role;
        message.value = 'Role updated for ' + user.email;
    } catch {
        message.value = 'Unable to change role. Check your connection.';
    } finally {
        saving.value = false;
    }
}
async function changePassword(user) {
    saving.value = true;
    message.value = '';
    try {
        const response = await fetch('/api/v1/users/' + user.id + '/password', {
            method: 'PUT',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ password: passwords[user.id]?.password, password_confirmation: passwords[user.id]?.confirmation }),
        });
        if (!response.ok) {
            const body = await response.json();
            message.value = body.errors?.password?.[0] || body.message || 'Unable to change password. Refresh and try again.';
            return;
        }
        passwords[user.id] = { password: '', confirmation: '' };
        passwordUserId.value = null;
        message.value = 'Password changed for ' + user.email;
    } catch {
        message.value = 'Unable to change password. Check your connection.';
    } finally {
        saving.value = false;
    }
}
const profile = inject('profile');
const date = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium' });
</script>

<template>
    <p v-if="message" role="status" class="px-5 py-2 text-sm wrap-anywhere">{{ message }}</p>
    <p v-if="!users.length" class="border-t border-slate-100 p-8 text-center text-sm text-slate-500">No users found.</p>
    <table v-else class="w-full table-fixed text-left text-sm">
        <thead class="bg-slate-50 text-xs font-medium text-slate-500">
            <tr>
                <th class="px-4 py-3 sm:px-6">User</th>
                <th class="w-32 sm:w-40">Role</th>
                <th class="hidden w-32 xl:table-cell">Joined</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <tr v-for="user in users" :key="user.id">
                <td class="px-4 py-5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <Avatar :name="user.name" class="hidden sm:grid" />
                        <div class="min-w-0 wrap-anywhere">
                            <p class="flex flex-wrap items-center gap-2 font-semibold">
                                {{ user.name }}
                                <button v-if="canManagePasswords && ['admin', 'superuser'].includes(user.role) && user.id !== profile.id"
                                    type="button" class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-1 text-xs font-medium text-teal-800 hover:bg-teal-100"
                                    @click="togglePasswordForm(user)">
                                    <KeyRound class="size-3" />Change password
                                </button>
                                <RouterLink v-if="user.id === profile.id" to="/profile"
                                    class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-1 text-xs font-medium text-teal-800 hover:bg-teal-100">
                                    <Pencil class="size-3" />Edit profile
                                </RouterLink>
                            </p>
                            <p class="mt-1 text-xs text-slate-500">{{ user.email }}</p>
                        </div>
                    </div>
                    <form v-if="passwordUserId === user.id" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="changePassword(user)">
                        <label class="grid gap-1 text-xs font-medium text-slate-600">New password
                            <input v-model="passwords[user.id].password" type="password" required minlength="12" autocomplete="new-password"
                                class="w-48 rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                        </label>
                        <label class="grid gap-1 text-xs font-medium text-slate-600">Confirm password
                            <input v-model="passwords[user.id].confirmation" type="password" required minlength="12" autocomplete="new-password"
                                class="w-48 rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                        </label>
                        <button class="action" :disabled="saving">Save password</button>
                        <button type="button" class="text-sm text-slate-600" :disabled="saving" @click="passwordUserId = null">Cancel</button>
                    </form>
                </td>
                <td>
                    <select v-if="roles && user.id !== profile.id" :value="user.role" :disabled="saving"
                        :aria-label="'Role for ' + user.email" class="max-w-full rounded-md border border-slate-300 p-1 text-xs sm:text-sm"
                        @change="changeRole(user, $event)">
                        <option v-for="role in roles" :key="role" :value="role">{{ roleLabel(role) }}</option>
                    </select>
                    <span v-else class="capitalize rounded-full bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800">
                    {{ roleLabel(user.role) }}
                </span></td>
                <td class="hidden text-xs text-slate-500 xl:table-cell">{{ user.created_at ? date.format(new Date(user.created_at)) : '—' }}</td>
            </tr>
        </tbody>
    </table>
</template>

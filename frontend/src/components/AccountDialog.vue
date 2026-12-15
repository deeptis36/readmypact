<script setup lang="ts">
import { onMounted, ref } from 'vue'

const home = new URL(import.meta.env.VITE_FRONTEND_URL || 'http://readmypact.local/')
const loginUrl = new URL('?auth=login', home).href
const onHomepage = location.origin === home.origin && location.pathname === '/'
const api = '/member.php/api/v1/auth/'
const dialog = ref<HTMLDialogElement>()
const form = ref<HTMLFormElement>()
const signedIn = ref(false)
const userName = ref('')
const roles = { individual: 'Individual', corporate: 'Corporate / Firm' } as const
const role = ref<keyof typeof roles>('individual')
const signup = ref(false)
const google = ref(false)
const busy = ref(false)
const error = ref('')
let token = ''

async function request(action: string, fields?: FormData) {
  busy.value = true
  error.value = ''
  try {
    const response = await fetch(api + action, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', ...(fields && { 'X-CSRF-TOKEN': token }) },
      method: fields ? 'POST' : 'GET',
      body: fields,
    })
    if ([419, 409].includes(response.status)) {
      await request('session')
      error.value = 'Your session changed. Please try again.'
      return
    }
    if (response.status === 429) {
      error.value = 'Too many attempts. Please wait a minute and try again.'
      return
    }
    const data = await response.json()
    if (response.status === 422) {
      error.value = Object.values<string[]>(data.errors)[0]?.[0] ?? data.message
      return
    }
    if (!response.ok || !data.token) throw new Error()
    token = data.token
    google.value = data.google
    signedIn.value = Boolean(data.user)
    userName.value = data.user?.name ?? ''
    if (signedIn.value && (fields || dialog.value?.open)) {
      location.assign('/upload')
      return
    }
    if (fields) dialog.value?.close()
  } catch {
    error.value = 'Unable to reach the account service. Please try again.'
  } finally {
    busy.value = false
  }
}

function openLink(event: MouseEvent) {
  if (!onHomepage || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
  event.preventDefault()
  open()
}

function open() {
  dialog.value?.showModal()
  if (!token && !busy.value) void request('session')
}

function reset(register = false) {
  role.value = 'individual'
  signup.value = register
  error.value = ''
  form.value?.reset()
}

function submit() {
  if (busy.value || !form.value) return
  if (!token) return request('session')
  return request(signup.value ? 'register' : 'login', new FormData(form.value))
}

onMounted(async () => {
  if (!onHomepage) return
  const url = new URL(location.href)
  const status = url.searchParams.get('auth')
  if (status === 'login') {
    url.searchParams.delete('auth')
    history.replaceState(null, '', url)
    open()
    return
  }
  await request('session')
  if (status === 'failed' || status === 'conflict' || status === 'signup') {
    url.searchParams.delete('auth')
    history.replaceState(null, '', url)
    open()
    if (status === 'signup') {
      signup.value = true
      return
    }
    error.value = status === 'conflict' ? 'This email already has an account. Log in with the original sign-in method.'
      : 'Google sign-in was cancelled or failed. Please try again.'
  }
})
</script>

<template>
  <a v-if="signedIn" class="account" href="/upload">{{ userName }}</a>
  <a v-else class="account" :href="loginUrl" aria-haspopup="dialog" aria-label="Log in for individuals and firms"
    @click="openLink">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
    Log in
  </a>
  <dialog v-if="onHomepage" ref="dialog" aria-labelledby="account-title" @close="reset()" @click.self="dialog?.close()">
    <form ref="form" @submit.prevent="submit">
      <button class="close" type="button" aria-label="Close" @click="dialog?.close()">×</button>
      <img src="/favicon.svg?v=2" alt="" width="38" height="38">
      <h2 id="account-title">{{ signup ? 'Create your account' : 'Welcome back' }}</h2>
      <div>
        <p>{{ signup ? 'Sign up for ReadMyPact' : 'Log in with your individual or firm account' }}</p>
        <fieldset v-if="signup">
          <legend>Account type</legend>
          <div class="choices">
            <label v-for="(title, value) in roles" :key="value">
              <input v-model="role" type="radio" name="role" :value="value" required>
              {{ title }}
            </label>
          </div>
          <small>Each email can have only one account type.</small>
        </fieldset>
        <a v-if="google" class="google" :href="api + 'google' + (signup ? '?role=' + role : '')">Continue with Google</a>
        <button v-else type="button" class="google" disabled>Continue with Google</button>
        <small v-if="!google && !busy">Google sign-in is currently unavailable.</small>
        <div class="divider">or use email</div>
        <label v-if="signup">Full name<input name="name" autocomplete="name" maxlength="255" required></label>
        <label>Email address<input name="email" type="email" autocomplete="email" maxlength="255" required></label>
        <label>Password<input name="password" type="password" :autocomplete="signup ? 'new-password' : 'current-password'"
          :minlength="signup ? 12 : undefined" :maxlength="signup ? 72 : undefined" :placeholder="signup ? 'At least 12 characters' : ''" required></label>
        <label v-if="signup">Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
      </div>
      <p v-if="error" role="alert">{{ error }}</p>
      <button class="submit" :disabled="busy" :formnovalidate="!token">
        {{ busy ? 'Please wait…' : !token ? 'Retry' : signup ? 'Create account' : 'Log in' }}
      </button>
      <p class="switch">
        {{ signup ? 'Already have an account?' : 'New to ReadMyPact?' }}
        <button type="button" :disabled="busy" @click="reset(!signup)">{{ signup ? 'Log in' : 'Sign up' }}</button>
      </p>
    </form>
  </dialog>
</template>

<style scoped>
.account, .submit, .google { border-radius: 9px; font-weight: 650; justify-content: center; background: var(--mint); color: var(--navy) }
.account { display: inline-flex; align-items: center; white-space: nowrap; font-size: 15px; padding: 9px 17px; gap: 7px }
.account:hover, .submit:hover { background: #90f5df }
dialog { width: min(420px, 94vw); border: none; border-radius: 22px; padding: 0; color: var(--ink); box-shadow: 0 24px 90px #05162d55 }
dialog::backdrop { background: #06162dd1; backdrop-filter: blur(4px) }
form { padding: 28px clamp(20px, 5vw, 36px); text-align: center; overflow-wrap: anywhere }
.close { position: absolute; right: 12px; top: 10px; justify-content: center; width: 40px; font-size: 26px; color: var(--body) }
h2 { font-size: 29px; margin: 6px 0 }
p, small, .divider { color: var(--body); font-size: 15px }
.google, .submit { display: flex; align-items: center; width: 100%; margin-top: 20px; min-height: 46px }
.google { background: white; border: 1px solid #bbc9d7 }
.google::before { content: 'G'; font: bold 21px Arial; margin-right: 10px; color: #3367d6 }
button:disabled { cursor: default; opacity: .65 }
small { font-size: 13px }
.divider { display: flex; gap: 12px; align-items: center; font-size: 13px; margin: 14px 0 }
.divider::before, .divider::after { content: ''; height: 1px; flex: 1; background: var(--line) }
label { display: block; text-align: left; font-size: 14px; font-weight: 600; margin-top: 12px }
fieldset { border: 0; padding: 0; margin: 14px 0 0; min-width: 0; text-align: left }
legend { font-weight: 600; font-size: 14px; padding: 0 }
.choices { display: flex; gap: 8px; margin: 5px 0 }
.choices label { flex: 1 auto; display: flex; align-items: center; gap: 6px; margin: 0; border: 1px solid #bbc9d7; padding: 9px; border-radius: 8px; cursor: pointer; line-height: 1.3 }
.choices label:has(:checked) { background: #e7fcf7; border-color: var(--teal); color: var(--teal) }
.choices input { margin: 0; accent-color: var(--teal) }
input:not([type="radio"]) { display: block; margin-top: 4px; width: 100%; padding: 10px 12px; line-height: 1.4; font-family: inherit; font-size: 16px; border: 1px solid #bbc9d7; border-radius: 8px }
.switch, [role="alert"] { margin-top: 16px; font-size: 14px }
.switch button { display: inline; color: var(--teal); font-weight: bold }
[role="alert"] { color: #a32929 }
@media (max-width: 800px) { .account { padding: 8px 11px; font-size: 14px } .account svg { display: none } }
</style>

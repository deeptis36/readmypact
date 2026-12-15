import { createApp } from 'vue';
import Login from './pages/auth/Login.vue';

const root = document.getElementById('login');
createApp(Login, { ...root.dataset }).mount(root);

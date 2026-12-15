import { createApp } from 'vue';
import AdminLayout from './layouts/AdminLayout.vue';
import router from './router';

const root = document.getElementById('admin');
createApp(AdminLayout, { ...root.dataset }).use(router).mount(root);

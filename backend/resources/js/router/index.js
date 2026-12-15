import { createRouter, createWebHistory } from 'vue-router';
import Dashboard from '../pages/Dashboard.vue';
import Users from '../pages/Users.vue';
import Profile from '../pages/Profile.vue';
import Status from '../pages/Status.vue';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', component: Dashboard, name: 'Dashboard' },
        { path: '/users', component: Users, name: 'Users' },
        { path: '/profile', component: Profile, name: 'My profile' },
        { path: '/status', component: Status, name: 'System status' },
    ],
    scrollBehavior: () => ({ top: 0 }),
});

router.afterEach(to => {
    document.title = to.name + ' · ReadMyPact Admin';
});

export default router;

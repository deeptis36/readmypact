import { createApp } from 'vue'
import './style.css'
import App from './App.vue'

if (location.pathname === '/upload') {
  import('./components/UploadPage.vue').then(({ default: UploadPage }) => createApp(UploadPage).mount('#app'))
} else if (location.pathname !== '/') {
  location.replace('/' + location.search + location.hash)
} else {
  createApp(App).mount('#app')
}

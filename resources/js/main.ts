import {createApp} from 'vue'
import {createPinia} from 'pinia'
import {createRouter, createWebHistory} from 'vue-router'
import App from './App.vue'
import './theme.css'
const routes = ['/', '/join/:code'].map(path=>({path,component:App}))
const router=createRouter({history:createWebHistory(),routes})
const app=createApp(App).use(createPinia()).use(router)
router.isReady().then(()=>app.mount('#app'))

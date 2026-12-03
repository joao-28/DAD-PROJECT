import { createRouter, createWebHistory } from 'vue-router'
import HomePage from '@/pages/home/HomePage.vue'
import AboutPage from '@/pages/about/AboutPage.vue'
import LoginPage from '@/pages/login/LoginPage.vue'
import SinglePlayerPage from '@/pages/singleplayer/SinglePlayerPage.vue'
import ComingSoonPage from '@/pages/ComingSoonPage.vue'
import GamePage from '@/pages/game/GamePage.vue'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'home',
      component: HomePage,
    },
    {
      path: '/about',
      name: 'about',
      component: AboutPage,
    },
    {
      path: '/login',
      name: 'login',
      component: LoginPage,
    },
    {
      path: '/singleplayer',
      name: 'singleplayer',
      component: SinglePlayerPage,
    },
    { 
      path: '/torneios', 
      name: 'torneios', 
      component: ComingSoonPage 
    },
    { 
      path: '/assistir', 
      name: 'assistir', 
      component: ComingSoonPage 
    },
    { 
      path: '/ranking', 
      name: 'ranking', 
      component: ComingSoonPage 
    },
    { 
      path: '/carteira', 
      name: 'carteira', 
      component: ComingSoonPage 
    },
    { 
      path: '/partida', 
      name: 'partida', 
      component: GamePage 
    },
  ],
})

export default router

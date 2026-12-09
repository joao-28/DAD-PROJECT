import { createRouter, createWebHistory } from 'vue-router'
import HomePage from '@/pages/home/HomePage.vue'
import AboutPage from '@/pages/about/AboutPage.vue'
import LoginPage from '@/pages/login/LoginPage.vue'
import RegisterPage from '@/pages/register/RegisterPage.vue'
import SinglePlayerPage from '@/pages/singleplayer/SinglePlayerPage.vue'
import ComingSoonPage from '@/pages/ComingSoonPage.vue'
import GamePage from '@/pages/game/GamePage.vue'
import LobbyPage from '@/pages/game/LobbyPage.vue'
import CasualGamePage from '@/pages/game/CasualGamePage.vue'
import RankingPage from '@/pages/ranking/RankingPage.vue'
import AssistPage from '@/pages/assist/AssistPage.vue'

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
      path: '/registo',
      name: 'register',
      component: RegisterPage,
    },
    {
      path: '/treino',
      name: 'treino',
      component: SinglePlayerPage,
    },
    {
      path: '/singleplayer',
      redirect: '/treino',
    },
    { 
      path: '/torneios', 
      name: 'torneios', 
      component: ComingSoonPage 
    },
    { 
      path: '/assistir', 
      name: 'assistir', 
      component: AssistPage 
    },
    { 
      path: '/ranking', 
      name: 'ranking', 
      component: RankingPage 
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
    {
      path: '/partida/:id',
      name: 'partida-online',
      component: CasualGamePage,
    },
    {
      path: '/jogar',
      name: 'jogar',
      component: LobbyPage,
    },
  ],
})

export default router

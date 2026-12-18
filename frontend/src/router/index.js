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
import GameHistoryPage from '@/pages/history/GameHistoryPage.vue'
import GameHistoryReplayPage from '@/pages/history/GameHistoryReplayPage.vue'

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
      path: '/register',
      name: 'register',
      component: RegisterPage,
    },
    {
      path: '/training',
      name: 'training',
      component: SinglePlayerPage,
    },
    {
      path: '/singleplayer',
      redirect: '/training',
    },
    { 
      path: '/tournaments', 
      name: 'tournaments', 
      component: ComingSoonPage 
    },
    { 
      path: '/watch', 
      name: 'watch', 
      component: AssistPage 
    },
    { 
      path: '/ranking', 
      name: 'ranking', 
      component: RankingPage 
    },
    { 
      path: '/wallet', 
      name: 'wallet', 
      component: ComingSoonPage 
    },
    { 
      path: '/game', 
      name: 'game', 
      component: GamePage 
    },
    {
      path: '/game/:id',
      name: 'game-online',
      component: CasualGamePage,
    },
    {
      path: '/play',
      name: 'play',
      component: LobbyPage,
    },
    {
      path: '/history',
      name: 'match-history',
      component: GameHistoryPage,
    },
    {
      path: '/history/:id',
      name: 'match-history-replay',
      component: GameHistoryReplayPage,
    },
  ],
})

export default router

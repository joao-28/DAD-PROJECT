import { createRouter, createWebHistory } from 'vue-router'
import HomePage from '@/pages/home/HomePage.vue'
import AboutPage from '@/pages/about/AboutPage.vue'
import LoginPage from '@/pages/login/LoginPage.vue'
import RegisterPage from '@/pages/register/RegisterPage.vue'
import SinglePlayerPage from '@/pages/singleplayer/SinglePlayerPage.vue'
import GamePage from '@/pages/game/GamePage.vue'
import LobbyPage from '@/pages/game/LobbyPage.vue'
import CasualGamePage from '@/pages/game/CasualGamePage.vue'
import RankingPage from '@/pages/ranking/RankingPage.vue'
import AssistPage from '@/pages/assist/AssistPage.vue'
import HistoryPage from '@/pages/history/HistoryPage.vue'
import ReplayPage from '@/pages/history/ReplayPage.vue'
import ProfilePage from '@/pages/profile/ProfilePage.vue'
import StatisticsPage from '@/pages/statistics/StatisticsPage.vue'
import SettingsPage from '@/pages/settings/SettingsPage.vue'
import WalletPage from '@/pages/wallet/WalletPage.vue'
import ThemesListPage from '@/pages/themes/ThemesListPage.vue'
import ThemeEditorPage from '@/pages/themes/ThemeEditorPage.vue'
import ShopPage from '@/pages/shop/ShopPage.vue'
import ReportBugPage from '@/pages/support/ReportBugPage.vue'
import TournamentsPage from '@/pages/tournaments/TournamentsPage.vue'
import TournamentDetailsPage from '@/pages/tournaments/TournamentDetailsPage.vue'
import NewTournamentPage from '@/pages/tournaments/NewTournamentPage.vue'
import AdminDashboardPage from '@/pages/admin/AdminDashboardPage.vue'
import AdminUsersPage from '@/pages/admin/AdminUsersPage.vue'
import AdminFinancePage from '@/pages/admin/AdminFinancePage.vue'
import AdminSettingsPage from '@/pages/admin/AdminSettingsPage.vue'
import AdminSupportPage from '@/pages/admin/AdminSupportPage.vue'
import { useAuthStore } from '@/stores/auth'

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
      component: TournamentsPage,
    },
    {
      path: '/tournaments/new',
      name: 'tournament-new',
      component: NewTournamentPage,
    },
    {
      path: '/tournaments/:id',
      name: 'tournament-details',
      component: TournamentDetailsPage,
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
      component: WalletPage 
    },
    {
      path: '/history',
      name: 'history',
      component: HistoryPage,
    },
    {
      path: '/history/:id',
      name: 'history-replay',
      component: ReplayPage,
    },
    {
      path: '/profile',
      name: 'profile',
      component: ProfilePage,
    },
    {
      path: '/statistics',
      name: 'statistics',
      component: StatisticsPage,
    },
    {
      path: '/settings',
      name: 'settings',
      component: SettingsPage,
    },
    {
      path: '/themes',
      name: 'themes',
      component: ThemesListPage,
    },
    {
      path: '/themes/:id',
      name: 'theme-editor',
      component: ThemeEditorPage,
    },
    {
      path: '/shop',
      name: 'shop',
      component: ShopPage,
    },
    {
      path: '/report-bug',
      name: 'report-bug',
      component: ReportBugPage,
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
      path: '/admin',
      name: 'admin',
      component: AdminDashboardPage,
      meta: { requiresAdmin: true },
    },
    {
      path: '/admin/users',
      name: 'admin-users',
      component: AdminUsersPage,
      meta: { requiresAdmin: true },
    },
    {
      path: '/admin/finance',
      name: 'admin-finance',
      component: AdminFinancePage,
      meta: { requiresAdmin: true },
    },
    {
      path: '/admin/settings',
      name: 'admin-settings',
      component: AdminSettingsPage,
      meta: { requiresAdmin: true },
    },
    {
      path: '/admin/support',
      name: 'admin-support',
      component: AdminSupportPage,
      meta: { requiresAdmin: true },
    },
  ],
})

router.beforeEach((to) => {
  if (!to.meta.requiresAdmin) return true

  const authStore = useAuthStore()

  if (!authStore.isLoggedIn) {
    return { path: '/login' }
  }

  if (authStore.currentUser?.role !== 'admin') {
    return { path: '/' }
  }

  return true
})

export default router

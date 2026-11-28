import { createRouter, createWebHistory } from 'vue-router'
import HomeView from '@/views/HomeView.vue'
import MatchesView from '@/views/MatchesView.vue'
import MatchDetailView from '@/views/MatchDetailView.vue'
import ConnexionView from '@/views/ConnexionView.vue'
import ForgotPasswordView from '@/views/ForgotPasswordView.vue'
import ResetPasswordView from '@/views/ResetPasswordView.vue'
import AccountView from '@/views/AccountView.vue'
import ComparateurView from '@/views/ComparateurView.vue'
import AdminDashboardView from '@/views/admin/AdminDashboardView.vue'
import AdminMatchesView from '@/views/admin/AdminMatchesView.vue'
import AdminMatchAnalysisView from '@/views/admin/AdminMatchAnalysisView.vue'
import AdminSubscribersView from '@/views/admin/AdminSubscribersView.vue'
import AdminReviewsView from '@/views/admin/AdminReviewsView.vue'
import AdminAnalyticsView from '@/views/admin/AdminAnalyticsView.vue'
import { api } from '@/api/client'
import ModelReliabilityView from '@/views/ModelReliabilityView.vue'
import NewsView from '@/views/NewsView.vue'
import PlayerListView from '@/views/PlayerListView.vue'
import PlayerProfileView from '@/views/PlayerProfileView.vue'
import TournamentDetailView from '@/views/TournamentDetailView.vue'
import CompetitionView from '@/views/CompetitionView.vue'
import CguView from '@/views/legal/CguView.vue'
import CgvView from '@/views/legal/CgvView.vue'
import PhotoCreditsView from '@/views/legal/PhotoCreditsView.vue'
import LegalNoticeView from '@/views/legal/LegalNoticeView.vue'
import PrivacyView from '@/views/legal/PrivacyView.vue'
import NotFoundView from '@/views/NotFoundView.vue'

// Correspondance directe avec le parcours principal décrit en section 5.2.1
// du cahier des charges.
const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'home', component: HomeView, meta: { title: 'TENNLY — Analyse Tennis et probabilité des matchs ATP WTA', description: 'Tennly analyse chaque match de tennis ATP et WTA avec des données réelles : probabilités de victoire, facteurs clés et fiabilité du modèle, pour anticiper les résultats.' } },
    { path: '/matchs', name: 'matches', component: MatchesView, meta: { title: 'Matchs en cours et à venir | Tennly', description: 'Tous les matchs ATP/WTA en cours et à venir, avec aperçu gratuit des analyses.' } },
    { path: '/matchs/:id', name: 'match-detail', component: MatchDetailView, props: true, meta: { requiresAuth: true, title: 'Analyse de match | Tennly', description: 'Probabilités, facteurs clés et analyse détaillée de ce match.' } },
    // ?plan=classique|vip|vip-annuel : voir connexion.html et section 3.9.
    { path: '/connexion', name: 'connexion', component: ConnexionView, meta: { title: 'Connexion | Tennly', description: 'Connecte-toi à ton compte Tennly pour accéder à tes analyses.' } },
    { path: '/mot-de-passe-oublie', name: 'forgot-password', component: ForgotPasswordView, meta: { title: 'Mot de passe oublié | Tennly', description: 'Réinitialise ton mot de passe Tennly.' } },
    { path: '/reinitialiser-mot-de-passe', name: 'reset-password', component: ResetPasswordView, meta: { title: 'Réinitialiser le mot de passe | Tennly', description: 'Choisis un nouveau mot de passe pour ton compte Tennly.' } },
    { path: '/fiabilite', name: 'model-reliability', component: ModelReliabilityView, meta: { title: 'Fiabilité du modèle | Tennly', description: 'Statistiques de fiabilité et méthodologie du modèle de prédiction Tennly.' } },
    // Page "Actualités" (06/11/2026, demande explicite : lien dans le header
    // entre Analyse et Fiabilité) — agrège de vraies actus tennis depuis des
    // flux RSS publics, voir NewsView.vue et App\Command\ImportTennisNewsCommand
    // côté backend.
    { path: '/actualites', name: 'news', component: NewsView, meta: { title: 'Actualités tennis | Tennly', description: "Les dernières actualités ATP et WTA, sélectionnées automatiquement depuis de grands médias sportifs." } },
    // Comparateur de joueurs : compare deux joueurs (classement, Elo global
    // + par surface, main dominante) hors contexte d'un match précis, et
    // propose une analyse complète à la demande — voir ComparateurView.vue.
    // Réservé à l'admin + aux abonnés (même règle que l'analyse complète
    // d'un match, voir le garde ci-dessous et Prediction.php côté backend).
    { path: '/comparateur', name: 'comparateur', component: ComparateurView, meta: { requiresSubscriptionOrAdmin: true, title: 'Comparateur de joueurs | Tennly', description: 'Compare deux joueurs ATP/WTA : classement, Elo global et par surface.' } },
    // Fiche joueur + liste cliquable (05/10/2026, demande CEO relayée par
    // Meshach) : volontairement publiques, sans meta requiresSubscription*
    // — mêmes données de base que celles déjà libres sur /matchs (identité,
    // classement, Elo). Seules les cartes "forme du moment"/"palmarès" à
    // l'intérieur de PlayerProfileView.vue restent gated côté backend
    // (PlayerSnapshotController/PlayerCareerStatsController), comme sur la
    // fiche match.
    { path: '/joueurs', name: 'player-list', component: PlayerListView, meta: { title: 'Joueurs ATP et WTA | Tennly', description: 'Classement, Elo et profil de tous les joueurs suivis par Tennly.' } },
    { path: '/joueurs/:id', name: 'player-profile', component: PlayerProfileView, props: true, meta: { title: 'Profil joueur | Tennly', description: 'Classement, Elo, forme du moment et palmarès de ce joueur.' } },
    // Fiche tournoi (même demande CEO) : {name} peut contenir espaces/tirets
    // (ex. "Roland-Garros"), vue-router encode/décode ce segment de route
    // automatiquement — voir TournamentDetailView.vue pour l'appel API
    // correspondant (encodeURIComponent explicite côté fetch).
    { path: '/competitions/:slug', name: 'competition', component: CompetitionView, meta: { title: 'Compétition | Tennly', description: 'Matchs à venir et derniers résultats de cette compétition sur Tennly.' } },
    { path: '/tournois/:name', name: 'tournament-detail', component: TournamentDetailView, props: true, meta: { title: 'Tournoi | Tennly', description: 'Matchs, joueurs et dates de ce tournoi sur Tennly.' } },
    { path: '/inscription', name: 'inscription', component: ConnexionView, meta: { title: 'Inscription | Tennly', description: 'Crée ton compte Tennly et choisis ta formule.' } },
    // "Mon compte" (profil, abonnement, mot de passe) — jusqu'ici cette route
    // existait mais pointait vers ConnexionView, la page n'était pas encore
    // développée (voir le commentaire historique dans ConnexionView.vue).
    { path: '/profil', name: 'profil', component: AccountView, meta: { requiresAuth: true, title: 'Mon compte | Tennly', description: 'Gère ton profil et ton abonnement Tennly.' } },

    // Pages légales (CGV, CGU, mentions légales, politique de confidentialité) :
    // les fichiers existaient déjà dans src/views/legal/ mais n'étaient
    // enregistrés sur aucune route — /cgv, /cgu, etc. renvoyaient une page
    // totalement blanche (aucune route ne matchait), et le lien "voir les
    // CGV" de PaywallModal.vue pointait donc dans le vide. Corrigé ici.
    // Crédits photos (21/11/2026) : obligatoire pour les photos Creative Commons des joueurs.
    { path: '/credits-photos', name: 'photo-credits', component: PhotoCreditsView, meta: { title: 'Crédits photos | Tennly', description: 'Auteurs et licences des photos de joueurs utilisées sur Tennly.' } },
    { path: '/cgv', name: 'cgv', component: CgvView, meta: { title: 'Conditions générales de vente | Tennly', description: 'Conditions générales de vente de Tennly.' } },
    { path: '/cgu', name: 'cgu', component: CguView, meta: { title: 'Conditions générales d\'utilisation | Tennly', description: 'Conditions générales d\'utilisation de Tennly.' } },
    { path: '/mentions-legales', name: 'legal-notice', component: LegalNoticeView, meta: { title: 'Mentions légales | Tennly', description: 'Mentions légales de Tennly.' } },
    { path: '/confidentialite', name: 'privacy', component: PrivacyView, meta: { title: 'Politique de confidentialité | Tennly', description: 'Politique de confidentialité et protection des données de Tennly.' } },

    // Back-office (section 3.7) — réservé ROLE_ADMIN, voir le garde ci-dessous.
    // Les noms de route (admin-dashboard / admin-matches / admin-match-analysis /
    // admin-subscribers) doivent rester exactement ceux-ci : AdminLayout.vue et
    // AdminDashboardView.vue y font référence directement (RouterLink :to="{ name: ... }").
    {
      path: '/admin',
      name: 'admin-dashboard',
      component: AdminDashboardView,
      meta: { requiresAdmin: true, title: 'Tableau de bord admin | Tennly' },
    },
    {
      path: '/admin/matchs',
      name: 'admin-matches',
      component: AdminMatchesView,
      meta: { requiresAdmin: true, title: 'Matchs (admin) | Tennly' },
    },
    {
      path: '/admin/matchs/:id',
      name: 'admin-match-analysis',
      component: AdminMatchAnalysisView,
      props: true,
      meta: { requiresAdmin: true, title: 'Analyse d\'un match (admin) | Tennly' },
    },
    {
      path: '/admin/abonnes',
      name: 'admin-subscribers',
      component: AdminSubscribersView,
      meta: { requiresAdmin: true, title: 'Abonnés (admin) | Tennly' },
    },
    // Modération des avis clients (04/11/2026) — voir ApproveReviewController/
    // RejectReviewController/DeleteReviewController côté backend.
    // Statistiques (28/11/2026) : visites, connexions, paniers, e-mails.
    {
      path: '/admin/statistiques',
      name: 'admin-analytics',
      component: AdminAnalyticsView,
      meta: { requiresAdmin: true, title: 'Statistiques (admin) | Tennly' },
    },
    {
      path: '/admin/avis',
      name: 'admin-reviews',
      component: AdminReviewsView,
      meta: { requiresAdmin: true, title: 'Avis (admin) | Tennly' },
    },

    // Catch-all 404 (03/11/2026) : avant ça, toute URL non reconnue (lien
    // mort, faute de frappe, ancien lien partagé) laissait vue-router ne
    // matcher aucune route et afficher une page totalement blanche, sans
    // navigation pour s'en sortir. Doit rester en dernier dans ce tableau
    // (vue-router 4 matche dans l'ordre de déclaration).
    { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFoundView, meta: { title: 'Page introuvable | Tennly', description: "Cette page n'existe pas sur Tennly." } },
  ],
})

// Un accès direct à une route /admin/* (F5, favori, saisie d'URL) arrive ici
// avant que App.vue ait eu le temps d'appeler fetchCurrentUser() dans son
// onMounted — donc auth.user peut être vide même si un token existe déjà. On
// le recharge ici si besoin avant de trancher, pour ne pas éjecter à tort un
// admin qui vient juste de rafraîchir la page.
router.beforeEach(async (to) => {
  if (!to.meta.requiresAdmin && !to.meta.requiresSubscriptionOrAdmin && !to.meta.requiresAuth) return true

  const { useAuthStore } = await import('@/stores/auth.js')
  const auth = useAuthStore()

  // Clic sur un match sans être connecté (21/11/2026) : page de connexion,
  // puis retour sur le tableau des matchs (fromAnalysis, voir ConnexionView).
  const loginQuery = to.name === 'match-detail' ? { redirect: to.fullPath, fromAnalysis: '1' } : { redirect: to.fullPath }

  if (!auth.isAuthenticated) {
    // 21/11/2026 : un match ouvert sans être connecté -> tableau des matchs
    // avec la popup de connexion (pas de page dédiée).
    if (to.name === 'match-detail') return { name: 'matches', query: { login: '1' } }
    return { name: 'connexion', query: loginQuery }
  }

  if (!auth.user) {
    try {
      await auth.fetchCurrentUser()
    } catch {
      return { name: 'connexion', query: loginQuery }
    }
  }

  if (to.meta.requiresAdmin && !auth.isAdmin) {
    return { name: 'matches' }
  }

  // Comparateur : admin OU abonné actif (voir hasActiveSubscription() côté
  // backend, User.php) — un utilisateur connecté mais non-abonné est
  // redirigé vers /matchs plutôt que /connexion, il est déjà authentifié.
  if (to.meta.requiresSubscriptionOrAdmin && !auth.isAdmin && !auth.hasActiveSubscription) {
    return { name: 'matches' }
  }

  return true
})

// SEO (13/10/2026, avant lancement) : applique le title/description défini
// sur chaque route (voir meta ci-dessus) au <title> et à la balise
// <meta name="description"> du document. afterEach (pas beforeEach) : on
// attend que la navigation soit résolue, pour ne jamais laisser le titre
// d'une page précédente sur une navigation annulée (ex. garde requiresAuth
// qui redirige vers /connexion).
let firstNavigation = true
router.afterEach((to) => {
  const defaultTitle = 'Tennly'
  const defaultDescription =
    'Tennly analyse chaque match ATP/WTA avec des données réelles : probabilités, facteurs clés et fiabilité du modèle.'

  document.title = to.meta.title || defaultTitle

  let descriptionTag = document.querySelector('meta[name="description"]')
  if (!descriptionTag) {
    descriptionTag = document.createElement('meta')
    descriptionTag.setAttribute('name', 'description')
    document.head.appendChild(descriptionTag)
  }
  descriptionTag.setAttribute('content', to.meta.description || defaultDescription)

  // SEO (23/11/2026) : l'index.html déclare https://tennly.fr/ comme URL
  // canonique ; sans mise à jour, Google considérerait chaque page (/matchs,
  // /actualites…) comme un doublon de l'accueil. On met donc l'URL canonique
  // (et og:url) à jour sur chaque page, sans paramètres de requête.
  const pageUrl = 'https://tennly.fr' + (to.path === '/' ? '/' : to.path.replace(/\/+$/, ''))
  let canonical = document.querySelector('link[rel="canonical"]')
  if (!canonical) {
    canonical = document.createElement('link')
    canonical.setAttribute('rel', 'canonical')
    document.head.appendChild(canonical)
  }
  canonical.setAttribute('href', pageUrl)
  document.querySelector('meta[property="og:url"]')?.setAttribute('content', pageUrl)
  document.querySelector('meta[property="og:title"]')?.setAttribute('content', document.title)
  document.querySelector('meta[property="og:description"]')?.setAttribute('content', descriptionTag.getAttribute('content'))

  // Pages privées (compte, admin, connexion) : pas d'indexation.
  const privatePage = Boolean(to.meta.requiresAuth || to.meta.requiresAdmin || to.meta.noindex) || to.name === 'not-found'
  let robots = document.querySelector('meta[name="robots"]')
  if (!robots) {
    robots = document.createElement('meta')
    robots.setAttribute('name', 'robots')
    document.head.appendChild(robots)
  }
  robots.setAttribute('content', privatePage ? 'noindex, follow' : 'index, follow')

  // Statistiques admin (28/11/2026) : une page vue par navigation, hors
  // admin. La provenance (Google, Instagram…) n'est envoyée qu'à l'arrivée
  // sur le site, pas à chaque page interne.
  if (!to.meta.requiresAdmin) {
    api.track(to.path, firstNavigation ? document.referrer : null)
  }
  firstNavigation = false
})

export default router

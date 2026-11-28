<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { RouterView, RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useTheme } from '@/composables/useTheme'
import { useCreditFilter } from '@/composables/useCreditFilter'
import { useCookieConsentStore } from '@/stores/cookieConsent'
import { adConversions } from '@/utils/adConversions'
import CookieConsentBanner from '@/components/CookieConsentBanner.vue'

const auth = useAuthStore()

// Mesure publicitaire (Google Ads, ChatGPT Ads) : chargée seulement après
// « Accepter » dans la bannière cookies, jamais avant (voir
// utils/adConversions.js). Un retrait du consentement coupe tout de suite le
// pixel ChatGPT Ads (et efface ses cookies) ; le tag Google Ads, lui, n'est
// plus chargé à partir du prochain chargement de page.
const cookieConsent = useCookieConsentStore()
watch(
  () => cookieConsent.adsAllowed,
  (allowed) => {
    if (allowed) adConversions.load()
    else adConversions.revoke()
  },
  { immediate: true },
)
const route = useRoute()
const router = useRouter()

// Menu mobile (hamburger) : la nav + les actions du header étaient une
// simple <nav> à plat, sans jamais s'adapter en dessous d'un certain seuil
// de largeur — sur téléphone, elle débordait purement et simplement du
// header. On la cache en CSS sous 860px et on la remplace par ce panneau
// déroulant, qui reprend les mêmes liens/conditions (auth.isAdmin, etc.).
// Fermé automatiquement à chaque changement de route pour ne jamais rester
// ouvert par-dessus la page suivante.
const mobileMenuOpen = ref(false)
function toggleMobileMenu() {
  mobileMenuOpen.value = !mobileMenuOpen.value
}
function closeMobileMenu() {
  mobileMenuOpen.value = false
}
watch(
  () => route.fullPath,
  () => {
    mobileMenuOpen.value = false
  },
)

// Le lien "Se connecter" du header emporte la page courante en ?redirect=
// (voir ConnexionView.vue) pour qu'un utilisateur qui cliquait sur un match
// précis y retourne après connexion, plutôt que d'atterrir systématiquement
// sur la liste générique des matchs.
// Page d'accueil en thème sombre (11/11/2026, refonte façon Visifoot — voir
// HomeView.vue) : le header suit, pour ne pas laisser une barre blanche
// au-dessus d'un hero sombre. Toutes les autres pages gardent le header clair.
// Thème sombre sur toutes les pages (comme la page d'accueil).
// Header sombre seulement sur l'accueil (hero bleu nuit) ; clair partout ailleurs (17/11/2026).
const isDarkPage = computed(() => route.name === 'home' || route.path.startsWith('/admin'))

// Thème bleu nuit / blanc (19/11/2026) : suit le mode sombre / clair du
// téléphone (voir composables/useTheme.js). Toutes les pages publiques suivent le thème ;
// l'accueil reste toujours bleu nuit (pas de bouton) et le back-office
// /admin reste en clair.
const { theme } = useTheme()
// Bouton "Crédit" dans le header, uniquement sur la page des matchs (19/11/2026).
const { creditOnly } = useCreditFilter()
const isThemedPage = computed(() => !!route.name && route.name !== 'home' && !route.path.startsWith('/admin'))
const isNight = computed(() => isThemedPage.value && theme.value === 'night')
const isMatchesNight = computed(() => route.name === 'matches' && isNight.value)

// Accueil : fond de page blanc (voir html.is-home dans tokens.css).
watch(
  () => [route.name, isNight.value, isMatchesNight.value, route.path.startsWith('/admin')],
  ([name, night, matchesNight, admin]) => {
    document.documentElement.classList.toggle('is-home', name === 'home')
    // Admin (28/11/2026) : bleu nuit sur toute la largeur, sans marges blanches.
    document.documentElement.classList.toggle('is-admin', admin)
    document.documentElement.classList.toggle('theme-night', night)
    document.documentElement.classList.toggle('is-matches-night', matchesNight)
    // Couleur de la barre du navigateur (Safari iPhone) : bleu nuit sur
    // l'accueil, bleu nuit Tennly en thème bleu nuit, blanc en thème blanc.
    document
      .querySelector('meta[name="theme-color"]')
      ?.setAttribute('content', name === 'home' ? '#030f23' : night || admin ? '#07152d' : '#f5f5f7')
  },
  { immediate: true },
)

const loginTarget = computed(() => ({
  name: 'connexion',
  query: route.name === 'connexion' ? {} : { redirect: route.fullPath },
}))

// auth.logout() existait déjà côté store (il vide les tokens en
// sessionStorage — voir client.js) mais rien dans l'interface ne l'appelait
// jamais : c'est pour ça que "se déconnecter" ne faisait rien. On appelle le
// store, puis on renvoie vers la liste des matchs — jamais vers une page qui
// exigerait justement d'être encore connecté (ex. /admin).
function handleLogout() {
  auth.logout()
  router.push('/matchs')
}

// Recharge l'utilisateur courant (et son statut d'abonnement, voir
// User::hasActiveSubscription() / GET /api/me) au chargement de l'app —
// sinon un rafraîchissement de page laisserait un abonné actif voir la popup
// paywall à tort, faute d'avoir jamais appelé fetchCurrentUser() ailleurs
// qu'après login()/register().
onMounted(() => {
  if (auth.isAuthenticated) {
    auth.fetchCurrentUser()
  }
})
</script>

<template>
  <header class="topbar" :class="{ 'topbar--dark': isDarkPage || isNight, 'topbar--night': isNight, 'topbar--home': route.name === 'home' && !mobileMenuOpen }">
    <RouterLink to="/" class="logo">
      <!-- Logo remplacé le 17/09/2026 (demande directe du CEO) : nouvelle
           icône "balle de tennis" fournie telle quelle, à la place de
           l'ancien mark dessiné en SVG ("trajectoire + balle"). Même
           fichier utilisé partout (favicon dans index.html, en-tête
           public ici, back-office dans AdminLayout.vue) pour une identité
           cohérente. -->
      <span class="mark">
        <img src="/logo-mark.png" alt="Tennly" class="mark-img" />
      </span>
      Tennly
    </RouterLink>
    <nav class="nav-desktop">
      <!-- Ordre changé le 09/11/2026 (sur demande explicite) : Actualités en
           premier, puis "Joueurs et compétitions" (pointe vers la page
           Joueurs existante, /joueurs) à la place d'"Analyse" — voir
           NewsView.vue et PlayerListView.vue. La route /matchs (et son lien
           "Lancer l'analyse" ailleurs sur le site) reste intacte, elle
           disparaît juste de ce menu. -->
      <!-- 13/11/2026 : "Tableau des matchs" (ex-"Analyse") remonte en premier,
           "Actualités" devient "Actualité tennis" et passe en dernier. -->
      <RouterLink to="/matchs">Tableau des matchs</RouterLink>
      <RouterLink to="/joueurs">Joueurs et compétitions</RouterLink>
      <!-- Comparateur retiré du menu le 09/09/2026 (décision produit : pas
           d'utilité claire identifiée, design pas à niveau avec le reste du
           site après sa refonte). La route /comparateur, son contrôleur et
           ses données restent tous intacts — seul le lien de navigation
           disparaît, décision facilement réversible si besoin. -->
      <RouterLink to="/actualites">Actualité tennis</RouterLink>

    </nav>

    <div class="header-actions">
      <!-- Bouton "Dashboard" visible uniquement pour un compte ROLE_ADMIN
           (section 3.7) — voir auth.isAdmin, dérivé de User::getRoles()
           exposé sur GET /api/me. Avant, ce lien existait mais se fondait
           dans la nav en simple texte gris ("Back-office") : pas assez
           visible. Ici c'est un vrai bouton, toujours affiché en tête de
           page tant qu'on est connecté en admin. -->
      <RouterLink v-if="auth.isAdmin" to="/admin" class="dashboard-btn">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none">
          <rect x="3" y="3" width="8" height="8" rx="2" stroke="currentColor" stroke-width="1.8" />
          <rect x="13" y="3" width="8" height="8" rx="2" stroke="currentColor" stroke-width="1.8" />
          <rect x="3" y="13" width="8" height="8" rx="2" stroke="currentColor" stroke-width="1.8" />
          <rect x="13" y="13" width="8" height="8" rx="2" stroke="currentColor" stroke-width="1.8" />
        </svg>
        Dashboard
      </RouterLink>

      <div v-if="auth.isAuthenticated" class="account">
        <span class="account-email">{{ auth.user?.email }}</span>
        <button type="button" class="cta-mini logout-btn" @click="handleLogout">Se déconnecter</button>
      </div>
      <RouterLink v-else :to="loginTarget" class="cta-mini">Se connecter</RouterLink>
    </div>


    <!-- Bouton hamburger : caché en desktop, seul visible sous 860px (voir
         média-requête). -->
    <button
      type="button"
      class="menu-toggle"
      :class="{ open: mobileMenuOpen }"
      :aria-expanded="mobileMenuOpen"
      aria-label="Ouvrir le menu"
      @click="toggleMobileMenu"
    >
      <span></span><span></span><span></span>
    </button>

    <!-- Panneau mobile : même contenu que nav-desktop + header-actions,
         affiché uniquement quand le hamburger est ouvert (et seulement sous
         860px, où nav-desktop/header-actions sont masqués en CSS). -->
    <Transition name="mobile-nav">
      <nav v-if="mobileMenuOpen" class="mobile-nav">
        <!-- Même ordre que nav-desktop ci-dessus (voir son commentaire). -->
        <RouterLink to="/matchs" @click="closeMobileMenu">Tableau des matchs</RouterLink>
        <RouterLink to="/joueurs" @click="closeMobileMenu">Joueurs et compétitions</RouterLink>
        <!-- Comparateur retiré du menu (voir le même commentaire dans
             nav-desktop ci-dessus). -->
        <RouterLink to="/actualites" @click="closeMobileMenu">Actualité tennis</RouterLink>
        <RouterLink v-if="auth.isAdmin" to="/admin" class="mobile-dashboard" @click="closeMobileMenu">
          Dashboard admin
        </RouterLink>

        <div class="mobile-divider"></div>

        <div v-if="auth.isAuthenticated" class="mobile-account">
          <span class="account-email">{{ auth.user?.email }}</span>
          <button type="button" class="logout-btn" @click="handleLogout">Se déconnecter</button>
        </div>
        <RouterLink v-else :to="loginTarget" class="cta-mini mobile-login" @click="closeMobileMenu">Se connecter</RouterLink>
      </nav>
    </Transition>
  </header>

  <main>
    <RouterView />
  </main>
  <!-- Liens légaux (17/11/2026) : l'accueil n'a plus de pied de page, ils
       restent donc accessibles depuis toutes les autres pages. -->
  <footer v-if="route.name !== 'home'" class="site-footer">
    <!-- Pages de l'agent IA de référencement, servies par le backend
         (HTML côté serveur), d'où un <a> et non un RouterLink. -->
    <a href="/analyses">Analyses</a>
    <RouterLink :to="{ name: 'legal-notice' }">Mentions légales</RouterLink>
    <RouterLink :to="{ name: 'privacy' }">Confidentialité</RouterLink>
    <RouterLink :to="{ name: 'cgu' }">CGU</RouterLink>
    <RouterLink :to="{ name: 'cgv' }">CGV</RouterLink>
    <RouterLink :to="{ name: 'photo-credits' }">Crédits photos</RouterLink>
    <!-- Rouvre la bannière : retirer son accord doit être aussi simple que le
         donner (CNIL). Un refus coupe alors la mesure publicitaire (voir le
         watch sur adsAllowed plus haut). -->
    <button type="button" class="footer-link-btn" @click="cookieConsent.reset()">Gérer les cookies</button>
    <span>© 2026 Tennly</span>
  </footer>
  <!-- Bannière de consentement : sans elle, personne ne peut accepter et la
       mesure publicitaire (Google Ads, ChatGPT Ads) ne se charge jamais. -->
  <CookieConsentBanner />
</template>

<style scoped>
.topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 22px 32px;
  /* Même couleur que le fond des pages (#f5f5f7), sans trait : aucune
     démarcation entre la barre du navigateur, le header et la page (17/11/2026). */
  border-bottom: 1px solid transparent;
  position: sticky;
  top: 0;
  background: rgba(245, 245, 247, 0.85);
  backdrop-filter: saturate(180%) blur(20px);
  -webkit-backdrop-filter: saturate(180%) blur(20px);
  z-index: 20;
}

/* Variante sombre du header (toutes les pages, voir isDarkPage). */
.topbar {
  transition:
    background-color 0.25s ease,
    border-color 0.25s ease;
}
.topbar--dark {
  /* Bleu nuit de la palette Tennly (17/11/2026), ex-vert foncé rgba(4, 24, 26). */
  background: rgba(7, 21, 45, 0.96);
  border-bottom-color: rgba(255, 255, 255, 0.08);
}
.topbar--dark .logo {
  color: #fff;
}
.topbar--dark nav {
  color: rgba(255, 255, 255, 0.68);
}
.topbar--dark nav a:hover {
  color: #fff;
}
.topbar--dark .cta-mini {
  color: #fff;
}
.topbar--dark .account-email {
  color: rgba(255, 255, 255, 0.6);
}
.topbar--dark .logout-btn {
  color: #fff;
  border-color: rgba(255, 255, 255, 0.25);
}
.topbar--dark .logout-btn:hover {
  background: rgba(255, 255, 255, 0.08);
}
.topbar--dark .menu-toggle span {
  background: #fff;
}
/* Thème bleu nuit (19/11/2026) : header bleu nuit #07152D, sans trait, pour
   se fondre dans le haut du dégradé de la page. */
.topbar--night {
  background: rgba(7, 21, 45, 0.86);
  border-bottom-color: transparent;
}

/* Accueil (17/11/2026) : header transparent posé sur la photo bleu nuit,
   texte blanc, logo "Tennly" centré en mobile ; il défile avec la page. */
.topbar.topbar--home {
  position: relative;
  background: transparent;
  border-bottom-color: transparent;
  backdrop-filter: none;
}
.topbar--home .logo,
.topbar--home nav,
.topbar--home .cta-mini {
  color: #fff;
}
.topbar--home .menu-toggle span {
  background: #fff;
}
@media (max-width: 860px) {
  .topbar.topbar--home {
    justify-content: center;
  }
  .topbar--home .menu-toggle {
    position: absolute;
    right: 20px;
    top: 50%;
    transform: translateY(-50%);
  }
}
.logo {
  display: flex;
  align-items: center;
  gap: 10px;
  font-weight: 700;
  font-size: 19px;
}

.logo .mark {
  /* Fond blanc + relief "carte" retirés (17/09/2026, demande explicite) :
     le fichier logo-mark.png a maintenant un fond transparent (le carré
     blanc autour de la balle a été enlevé au traitement d'image), donc le
     logo flotte directement sur le header, sans carré derrière lui. */
  width: 30px;
  height: 30px;
  display: flex;
  align-items: center;
  justify-content: center;
}
.logo .mark-img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  display: block;
}

nav {
  display: flex;
  gap: 34px;
  font-size: 14px;
  color: var(--grey);
}

.cta-mini {
  font-size: 14px;
  font-weight: 600;
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 16px;
}

.dashboard-btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  background: var(--green);
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  padding: 9px 16px;
  border-radius: 999px;
}

.dashboard-btn:hover {
  background: var(--green2);
}

.account {
  display: flex;
  align-items: center;
  gap: 14px;
}

.account-email {
  font-size: 13px;
  color: var(--grey);
}

.logout-btn {
  background: none;
  border: 1px solid var(--line);
  border-radius: 999px;
  padding: 7px 16px;
  cursor: pointer;
  color: var(--ink);
}

.logout-btn:hover {
  background: var(--card);
}

main {
  max-width: 1120px;
  margin: 0 auto;
  padding: 0 var(--page-gutter);
}
/* Admin : le back-office prend toute la largeur (pas de marges blanches). */
:global(html.is-admin) main {
  max-width: none;
  padding: 0;
}

/* -- Menu mobile (hamburger) -- */
.menu-toggle {
  display: none;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  gap: 5px;
  width: 38px;
  height: 38px;
  border: none;
  background: none;
  cursor: pointer;
  flex: none;
}
.menu-toggle span {
  display: block;
  width: 20px;
  height: 2px;
  border-radius: 2px;
  background: var(--ink);
  transition:
    transform 0.25s ease,
    opacity 0.2s ease;
}
.menu-toggle.open span:nth-child(1) {
  transform: translateY(7px) rotate(45deg);
}
.menu-toggle.open span:nth-child(2) {
  opacity: 0;
}
.menu-toggle.open span:nth-child(3) {
  transform: translateY(-7px) rotate(-45deg);
}

.mobile-nav {
  display: none;
}

@media (max-width: 860px) {
  .topbar {
    padding: 16px 20px;
  }
  .nav-desktop,
  .header-actions {
    display: none;
  }
  .menu-toggle {
    display: flex;
  }
  .mobile-nav {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    background: #fff;
    border-bottom: 1px solid var(--line);
    box-shadow: 0 16px 30px rgba(0, 0, 0, 0.08);
    padding: 10px 20px 18px;
  }
  .mobile-nav a {
    padding: 13px 4px;
    font-size: 15px;
    color: var(--ink);
    border-bottom: 1px solid var(--line);
  }
  .mobile-nav .mobile-dashboard {
    color: var(--green);
    font-weight: 700;
  }
  .mobile-divider {
    display: none;
  }
  .mobile-account {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 4px 4px;
  }
  .mobile-account .account-email {
    font-size: 13px;
    color: var(--grey);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  /* Sélecteur ".mobile-nav a" (class + balise) ci-dessus est plus spécifique
     qu'un simple ".mobile-login" : son "color: var(--ink)" gagnait toujours
     sur le "color: #fff" voulu ici, et --ink vaut la même couleur presque
     noire que le fond --btn du bouton -> texte invisible sur fond sombre.
     On répète "a.mobile-login" pour égaler/dépasser cette spécificité. */
  .mobile-nav a.mobile-login {
    display: block;
    text-align: center;
    margin-top: 10px;
    padding: 12px;
    border-radius: 999px;
    background: var(--btn);
    color: #fff;
  }

  /* Panneau mobile en variante sombre (page d'accueil). */
  .topbar--dark .mobile-nav {
    background: #07152d;
    border-bottom-color: rgba(255, 255, 255, 0.1);
    box-shadow: 0 16px 30px rgba(0, 0, 0, 0.45);
  }
  .topbar--dark .mobile-nav a {
    color: #fff;
    border-bottom-color: rgba(255, 255, 255, 0.1);
  }
  .topbar--dark .mobile-nav a.mobile-login {
    background: #fff;
    color: #07152d;
  }
  .topbar--dark .mobile-nav .mobile-dashboard {
    color: #fff;
  }
  .topbar--dark .mobile-account .account-email {
    color: rgba(255, 255, 255, 0.6);
  }
  .topbar--night .mobile-nav {
    background: #07152d;
  }
}

@media (max-width: 480px) {
  .logo {
    font-size: 17px;
  }
}

.mobile-nav-enter-active,
.mobile-nav-leave-active {
  transition:
    opacity 0.2s ease,
    transform 0.2s ease;
}
.mobile-nav-enter-from,
.mobile-nav-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

.site-footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px 18px;
  padding: 28px 20px 36px;
  font-size: 12.5px;
  color: var(--grey);
}
.site-footer a:hover,
.footer-link-btn:hover {
  color: var(--ink);
}
/* Bouton qui ressemble aux liens voisins du pied de page. */
.footer-link-btn {
  background: none;
  border: none;
  padding: 0;
  font: inherit;
  color: inherit;
  cursor: pointer;
}

/* Accueil (18/11/2026) : en-tête réduit au seul mot "Tennly", centré —
   ni balle, ni menu, ni liens, ni bouton de connexion. */
.topbar--home .logo .mark,
.topbar--home .menu-toggle,
.topbar--home .nav-desktop,
.topbar--home .header-actions {
  display: none !important;
}
.topbar.topbar--home {
  justify-content: center;
}
.topbar--home .logo {
  margin: 0 auto;
  font-size: 22px;
  letter-spacing: -0.01em;
}
/* Header opaque (19/11/2026) — corrige la barre Safari qui passait du bleu
   au blanc "sans raison". Sur iOS 26, Safari colore la barre du haut
   d'après le header collant : avec un fond semi-transparent (85 % + flou),
   il voyait le contenu qui défile dessous et changeait de couleur ; la
   transition de couleur lui faisait aussi capter une couleur intermédiaire
   en changeant de page. Fond plein, sans flou ni transition = couleur stable. */
.topbar {
  background: #f5f5f7;
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
  transition: none;
}
.topbar--dark,
.topbar--night {
  background: #07152d;
}
/* Bouton "Crédit" du header (page des matchs, 19/11/2026). */
.credit-btn {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 38px;
  margin-left: 16px;
  padding: 0 14px;
  border: 1px solid rgba(7, 21, 45, 0.1);
  border-radius: 999px;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease, transform 0.15s ease;
}
.credit-btn:active {
  transform: scale(0.96);
}
.credit-btn svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.credit-btn.active {
  border-color: #07152d;
  background: #07152d;
  color: #fff;
}
.topbar--dark .credit-btn.active,
.topbar--night .credit-btn.active {
  border-color: #fff;
  background: #fff;
  color: #07152d;
}
.topbar--dark .credit-btn:not(.active) {
  border-color: transparent;
  background: rgba(130, 144, 168, 0.18);
  color: #fff;
}
.credit-btn:focus-visible {
  outline: 2px solid #8290a8;
  outline-offset: 2px;
}
@media (max-width: 860px) {
  /* Mobile : à droite, juste avant le menu (et non au milieu du header). */
  .credit-btn {
    margin-left: auto;
    margin-right: 10px;
  }
}
</style>
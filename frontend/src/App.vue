<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { RouterView, RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useCookieConsentStore } from '@/stores/cookieConsent'
import { googleAds } from '@/utils/googleAds'
import TIcon from '@/components/ui/TIcon.vue'

const auth = useAuthStore()

// Tag Google Ads : chargé seulement après « Accepter » dans la bannière
// cookies, jamais avant (voir utils/googleAds.js). Un refus ultérieur prend
// effet au prochain chargement de page.
const cookieConsent = useCookieConsentStore()
watch(
  () => cookieConsent.adsAllowed,
  (allowed) => {
    if (allowed) googleAds.load()
  },
  { immediate: true },
)
const route = useRoute()
const router = useRouter()

// Menu mobile : la nav desktop est masquée sous 860px et remplacée par ce
// panneau, fermé à chaque changement de route.
const mobileMenuOpen = ref(false)
function toggleMobileMenu() {
  mobileMenuOpen.value = !mobileMenuOpen.value
}
watch(
  () => route.fullPath,
  () => {
    mobileMenuOpen.value = false
  },
)

// « Se connecter » emporte la page courante en ?redirect= (voir ConnexionView.vue).
const loginTarget = computed(() => ({
  name: 'connexion',
  query: route.name === 'connexion' ? {} : { redirect: route.fullPath },
}))

function handleLogout() {
  auth.logout()
  router.push('/matchs')
}

// Recharge l'utilisateur (et son abonnement) au démarrage, sinon un abonné
// verrait la popup paywall après un rafraîchissement.
onMounted(() => {
  if (auth.isAuthenticated) {
    auth.fetchCurrentUser()
  }
})

const NAV = [
  { to: '/matchs', label: 'Matchs' },
  { to: '/joueurs', label: 'Joueurs et tournois' },
  { to: '/fiabilite', label: 'Bilan du modèle' },
  { to: '/actualites', label: 'Actualité' },
]
</script>

<template>
  <a class="skip" href="#contenu">Aller au contenu</a>
  <header class="topbar">
    <div class="topbar-inner">
      <RouterLink to="/" class="logo" aria-label="Tennly, accueil">
        <img src="/logo-mark.png" alt="" class="logo-mark" width="26" height="26" />
        <span class="logo-word">Tennly</span>
      </RouterLink>

      <nav class="nav-desktop" aria-label="Navigation principale">
        <RouterLink v-for="item in NAV" :key="item.to" :to="item.to">{{ item.label }}</RouterLink>
      </nav>

      <div class="header-actions">
        <RouterLink v-if="auth.isAdmin" to="/admin" class="admin-link">
          <TIcon name="grid" :size="14" />Admin
        </RouterLink>
        <template v-if="auth.isAuthenticated">
          <RouterLink to="/profil" class="account-link">Mon compte</RouterLink>
          <button type="button" class="text-btn" @click="handleLogout">Se déconnecter</button>
        </template>
        <RouterLink v-else :to="loginTarget" class="t-btn t-btn--ghost login-btn">Se connecter</RouterLink>
      </div>

      <button
        type="button"
        class="menu-toggle"
        :class="{ open: mobileMenuOpen }"
        :aria-expanded="mobileMenuOpen"
        aria-controls="menu-mobile"
        :aria-label="mobileMenuOpen ? 'Fermer le menu' : 'Ouvrir le menu'"
        @click="toggleMobileMenu"
      >
        <span></span><span></span>
      </button>
    </div>

    <Transition name="mobile-nav">
      <nav v-if="mobileMenuOpen" id="menu-mobile" class="mobile-nav" aria-label="Navigation principale">
        <RouterLink v-for="item in NAV" :key="item.to" :to="item.to">{{ item.label }}</RouterLink>
        <RouterLink v-if="auth.isAdmin" to="/admin">Admin</RouterLink>
        <template v-if="auth.isAuthenticated">
          <RouterLink to="/profil">Mon compte</RouterLink>
          <button type="button" class="mobile-logout" @click="handleLogout">Se déconnecter</button>
        </template>
        <RouterLink v-else :to="loginTarget" class="t-btn mobile-login">Se connecter</RouterLink>
      </nav>
    </Transition>
  </header>

  <main id="contenu">
    <RouterView />
  </main>

  <footer class="site-footer">
    <div class="footer-inner">
      <p class="footer-note">
        Tennly aide à lire un match. Ce n'est pas un conseil de pari et aucun résultat n'est garanti.
      </p>
      <nav class="footer-links" aria-label="Informations légales">
        <RouterLink :to="{ name: 'model-reliability' }">Bilan du modèle</RouterLink>
        <!-- Pages de l'agent IA de référencement, servies par le backend
             (HTML côté serveur), d'où un <a> et non un RouterLink. -->
        <a href="/analyses">Analyses</a>
        <RouterLink :to="{ name: 'legal-notice' }">Mentions légales</RouterLink>
        <RouterLink :to="{ name: 'privacy' }">Confidentialité</RouterLink>
        <RouterLink :to="{ name: 'cgu' }">CGU</RouterLink>
        <RouterLink :to="{ name: 'cgv' }">CGV</RouterLink>
      </nav>
      <span class="footer-copy">© 2026 Tennly</span>
    </div>
  </footer>
</template>

<style scoped>
.skip {
  position: absolute;
  left: 12px;
  top: -60px;
  z-index: 50;
  padding: 8px 12px;
  background: var(--ink);
  color: var(--paper);
  border-radius: var(--r-control);
}
.skip:focus {
  top: 12px;
}

.topbar {
  position: sticky;
  top: 0;
  z-index: 20;
  background: var(--paper);
  border-bottom: 1px solid var(--rule);
}
.topbar-inner {
  display: flex;
  align-items: center;
  gap: 40px;
  max-width: var(--page-max);
  margin: 0 auto;
  padding: 0 var(--page-gutter);
  height: 64px;
}

.logo {
  display: inline-flex;
  align-items: center;
  gap: 9px;
}
.logo-mark {
  width: 26px;
  height: 26px;
  object-fit: contain;
}
.logo-word {
  font-stretch: 75%;
  font-weight: 800;
  font-size: 1.375rem;
  letter-spacing: -0.01em;
  text-transform: uppercase;
}

.nav-desktop {
  display: flex;
  align-items: stretch;
  gap: 28px;
  height: 100%;
  font-size: var(--fs-md);
  font-weight: 550;
  color: var(--ink-2);
}
.nav-desktop a {
  display: flex;
  align-items: center;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  transition:
    color 0.15s ease,
    border-color 0.15s ease;
}
.nav-desktop a:hover {
  color: var(--ink);
}
.nav-desktop a.router-link-active {
  color: var(--ink);
  border-bottom-color: var(--ink);
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 18px;
  margin-left: auto;
  font-size: var(--fs-sm);
  font-weight: 600;
}
.admin-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 9px;
  border-radius: var(--r-control);
  background: var(--lime);
}
.account-link:hover,
.text-btn:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}
.text-btn {
  background: none;
  border: none;
  padding: 0;
  cursor: pointer;
  color: var(--ink-2);
  font-weight: 600;
}
.login-btn {
  min-height: 36px;
  padding: 0 14px;
  font-size: var(--fs-sm);
}

.menu-toggle {
  display: none;
  position: relative;
  width: 40px;
  height: 40px;
  margin-left: auto;
  border: none;
  background: none;
  cursor: pointer;
}
.menu-toggle span {
  position: absolute;
  left: 10px;
  width: 20px;
  height: 2px;
  background: var(--ink);
  transition: transform 0.2s var(--ease-out);
}
.menu-toggle span:nth-child(1) {
  top: 15px;
}
.menu-toggle span:nth-child(2) {
  top: 23px;
}
.menu-toggle.open span:nth-child(1) {
  transform: translateY(4px) rotate(45deg);
}
.menu-toggle.open span:nth-child(2) {
  transform: translateY(-4px) rotate(-45deg);
}

.mobile-nav {
  display: none;
}

main {
  max-width: var(--page-max);
  margin: 0 auto;
  padding: 0 var(--page-gutter);
  min-height: 60vh;
}

.site-footer {
  margin-top: 96px;
  border-top: 1px solid var(--rule);
}
.footer-inner {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 12px 28px;
  max-width: var(--page-max);
  margin: 0 auto;
  padding: 28px var(--page-gutter) 40px;
  font-size: var(--fs-sm);
  color: var(--ink-3);
}
.footer-note {
  margin: 0;
  flex: 1 1 320px;
  max-width: 52ch;
}
.footer-links {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 18px;
}
.footer-links a:hover {
  color: var(--ink);
}

@media (max-width: 860px) {
  .topbar-inner {
    height: 56px;
  }
  .nav-desktop,
  .header-actions {
    display: none;
  }
  .menu-toggle {
    display: block;
  }
  .mobile-nav {
    display: flex;
    flex-direction: column;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    padding: 4px var(--page-gutter) 20px;
    background: var(--paper);
    border-bottom: 1px solid var(--rule-strong);
  }
  .mobile-nav a,
  .mobile-logout {
    padding: 14px 0;
    border-bottom: 1px solid var(--rule);
    font-size: var(--fs-lg);
    font-weight: 600;
    text-align: left;
  }
  .mobile-nav a.router-link-active {
    text-decoration: underline;
    text-decoration-thickness: 2px;
    text-underline-offset: 5px;
  }
  .mobile-logout {
    background: none;
    border-left: none;
    border-right: none;
    border-top: none;
    cursor: pointer;
    color: var(--ink-2);
  }
  .mobile-nav a.mobile-login {
    margin-top: 16px;
    border-bottom: 1px solid var(--ink);
    text-align: center;
    font-size: var(--fs-md);
  }
}

.mobile-nav-enter-active,
.mobile-nav-leave-active {
  transition:
    opacity 0.18s ease,
    transform 0.18s var(--ease-out);
}
.mobile-nav-enter-from,
.mobile-nav-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}
</style>

// Thème du site (19/11/2026) : suit automatiquement le réglage du téléphone
// ou de l'ordinateur (prefers-color-scheme). Mode sombre -> bleu nuit Tennly,
// mode clair -> blanc. Change en direct si l'utilisateur bascule pendant
// qu'il est sur le site. Pas de bouton : c'est le système qui décide.
// Le petit script de index.html applique le même choix dès le chargement
// (pas de flash blanc).
import { ref } from 'vue'

const mq = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null

// État partagé par toute l'application (un seul ref pour tous les composants).
const theme = ref(mq?.matches ? 'night' : 'day')
mq?.addEventListener?.('change', (e) => {
  theme.value = e.matches ? 'night' : 'day'
})

export function useTheme() {
  return { theme }
}

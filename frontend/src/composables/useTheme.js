// Thème du site (19/11/2026) : bleu nuit par défaut, blanc au choix.
// Le choix est mémorisé dans le navigateur (localStorage) et appliqué dès le
// chargement par le petit script de index.html (pas de flash blanc).
// Pour l'instant, seules l'accueil (toujours bleu nuit) et la page des matchs
// suivent ce thème ; les autres pages seront ajoutées une par une.
import { ref } from 'vue'

const STORAGE_KEY = 'tennly-theme'

function readStoredTheme() {
  try {
    return localStorage.getItem(STORAGE_KEY) === 'day' ? 'day' : 'night'
  } catch {
    return 'night'
  }
}

// État partagé par toute l'application (un seul ref pour tous les composants).
const theme = ref(typeof window !== 'undefined' ? readStoredTheme() : 'night')

function setTheme(value) {
  theme.value = value === 'day' ? 'day' : 'night'
  try {
    localStorage.setItem(STORAGE_KEY, theme.value)
  } catch {
    // Navigation privée stricte : le choix vaut seulement pour cette visite.
  }
}

function toggleTheme() {
  setTheme(theme.value === 'night' ? 'day' : 'night')
}

export function useTheme() {
  return { theme, setTheme, toggleTheme }
}

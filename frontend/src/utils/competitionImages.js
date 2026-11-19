// Images des compétitions (19/11/2026), même logique que la page Joueurs et
// compétitions : photo du Grand Chelem si c'en est un, sinon une photo de nos
// fichiers selon la surface. Aucune image téléchargée pour l'occasion.
import { GRAND_SLAMS } from '@/utils/playerVisuals'

export const SURFACE_IMAGES = {
  dur: '/images/hero-dur-coucher-soleil.jpg',
  terre_battue: '/images/hero-terre-montecarlo.jpg',
  gazon: GRAND_SLAMS.wimbledon.img,
  indoor: '/images/courts-aerial.jpg',
}

export const SLUG_SLAMS = {
  'australian-open': 'australian open',
  'roland-garros': 'roland-garros',
  wimbledon: 'wimbledon',
  'us-open': 'us open',
}

export function normSurface(s) {
  const k = String(s ?? '').toLowerCase()
  if (['hard', 'dur'].includes(k)) return 'dur'
  if (['clay', 'terre_battue', 'terre battue'].includes(k)) return 'terre_battue'
  if (['grass', 'gazon'].includes(k)) return 'gazon'
  if (['indoor', 'carpet', 'moquette'].includes(k)) return 'indoor'
  return k || 'dur'
}

export function competitionImage(name, surface, slug) {
  const slam = GRAND_SLAMS[SLUG_SLAMS[slug]] ?? GRAND_SLAMS[(name ?? '').trim().toLowerCase()]
  if (slam) return slam.img
  return SURFACE_IMAGES[normSurface(surface)] ?? SURFACE_IMAGES.dur
}

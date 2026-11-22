// Images des compétitions (19/11/2026), même logique que la page Joueurs et
// compétitions : photo du Grand Chelem si c'en est un, sinon une photo de nos
// fichiers selon la surface. Aucune image téléchargée pour l'occasion.
import { GRAND_SLAMS } from '@/utils/playerVisuals'

export const SURFACE_IMAGES = {
  dur: 'https://images.unsplash.com/photo-1622163642998-1ea32b0bbc67?w=1920&fm=jpg&q=80&auto=format&fit=crop',
  terre_battue: 'https://images.pexels.com/photos/5739115/pexels-photo-5739115.jpeg?auto=compress&cs=tinysrgb&w=1920',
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

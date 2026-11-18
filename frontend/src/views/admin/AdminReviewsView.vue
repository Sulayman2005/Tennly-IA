<script setup>
import { ref, computed, onMounted } from 'vue'
import { api } from '@/api/client'
import AdminLayout from '@/components/admin/AdminLayout.vue'

// Modération des avis clients (04/11/2026, voir Review.php côté backend
// pour le contexte complet) : GET /api/reviews renvoie TOUS les avis
// (pending/approved/rejected) pour un compte ROLE_ADMIN — voir
// PublishedReviewExtension, qui ne filtre que pour un non-admin — donc pas
// besoin d'un endpoint séparé pour la liste de modération.
const reviews = ref([])
const loading = ref(true)
const error = ref(null)
const statusFilter = ref('pending')
const actingOnId = ref(null)

const STATUS_LABELS = { pending: 'en attente', approved: 'approuvé', rejected: 'rejeté' }

async function load() {
  loading.value = true
  try {
    reviews.value = await api.getReviews()
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}
onMounted(load)

const filtered = computed(() => {
  if (!statusFilter.value) return reviews.value
  return reviews.value.filter((r) => r.status === statusFilter.value)
})

const pendingCount = computed(() => reviews.value.filter((r) => r.status === 'pending').length)

function dateLabel(iso) {
  return iso ? new Date(iso).toLocaleDateString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }) : '—'
}

async function approve(review) {
  actingOnId.value = review.id
  try {
    await api.approveReview(review.id)
    review.status = 'approved'
  } catch (e) {
    error.value = e
  } finally {
    actingOnId.value = null
  }
}

async function reject(review) {
  actingOnId.value = review.id
  try {
    await api.rejectReview(review.id)
    review.status = 'rejected'
  } catch (e) {
    error.value = e
  } finally {
    actingOnId.value = null
  }
}

async function remove(review) {
  // Suppression définitive (voir DeleteReviewController côté backend,
  // contrairement au rejet qui garde une trace) : confirmation native
  // volontaire avant un geste irréversible, même logique que les autres
  // actions destructrices du site.
  if (!window.confirm(`Supprimer définitivement l'avis de ${review.authorName} ?`)) return
  actingOnId.value = review.id
  try {
    await api.deleteReview(review.id)
    reviews.value = reviews.value.filter((r) => r.id !== review.id)
  } catch (e) {
    error.value = e
  } finally {
    actingOnId.value = null
  }
}
</script>

<template>
  <AdminLayout>
    <div class="head">
      <h1>Avis</h1>
      <p class="sub">
        {{ reviews.length }} avis au total
        <span v-if="pendingCount > 0" class="pending-flag">· {{ pendingCount }} en attente de modération</span>
      </p>
    </div>

    <div class="card filters">
      <label>
        Statut
        <select v-model="statusFilter">
          <option value="">Tous</option>
          <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
        </select>
      </label>
    </div>

    <p v-if="loading">Chargement…</p>
    <p v-else-if="error" class="err">Impossible de charger les avis.</p>
    <p v-else-if="filtered.length === 0" class="card empty">Aucun avis ne correspond.</p>

    <div v-for="r in filtered" :key="r.id" class="card review-row">
      <div class="who">
        <div class="avatar">{{ (r.authorName || '?')[0].toUpperCase() }}</div>
        <div>
          <div class="name">{{ r.authorName }}</div>
          <div class="date">{{ dateLabel(r.createdAt) }}</div>
        </div>
      </div>
      <div class="rating" :aria-label="r.rating + ' sur 5 étoiles'">
        <span v-for="n in 5" :key="n" class="dot" :class="{ filled: n <= r.rating }">★</span>
      </div>
      <p class="comment">{{ r.comment }}</p>
      <span class="badge" :class="r.status">{{ STATUS_LABELS[r.status] ?? r.status }}</span>
      <div class="actions">
        <button
          v-if="r.status !== 'approved'"
          class="act approve"
          :disabled="actingOnId === r.id"
          @click="approve(r)"
        >
          Approuver
        </button>
        <button
          v-if="r.status !== 'rejected'"
          class="act reject"
          :disabled="actingOnId === r.id"
          @click="reject(r)"
        >
          Rejeter
        </button>
        <button class="act delete" :disabled="actingOnId === r.id" @click="remove(r)">Supprimer</button>
      </div>
    </div>
  </AdminLayout>
</template>

<style scoped>
.head {
  margin: 10px 4px 20px;
}
h1 {
  font-size: 26px;
  font-weight: 700;
  margin: 0;
}
.sub {
  color: var(--grey);
  font-size: 13px;
  margin-top: 4px;
}
.pending-flag {
  color: var(--amber);
  font-weight: 600;
}
.err {
  color: var(--red);
}
.empty {
  color: var(--grey);
  font-size: 14px;
}

.filters {
  display: flex;
  gap: 18px;
  margin-bottom: 18px;
}
.filters label {
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
  color: var(--grey);
}
.filters select {
  border: 1px solid var(--line);
  background: var(--admin-bg);
  border-radius: var(--adm-radius-sm);
  padding: 8px 12px;
  font-size: 13px;
  font-family: inherit;
  color: var(--ink);
  min-width: 180px;
}
.filters select:focus {
  outline: none;
  border-color: var(--green);
}

.review-row {
  display: flex;
  align-items: center;
  gap: 18px;
  margin-bottom: 10px;
  flex-wrap: wrap;
  padding: 18px 22px;
}
.who {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 180px;
}
.avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: var(--green);
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex: none;
}
.name {
  font-weight: 700;
  font-size: 14px;
}
.date {
  font-size: 11.5px;
  color: var(--grey);
  font-family: var(--mono);
}
.rating {
  display: flex;
  gap: 1px;
  flex: none;
}
.dot {
  color: var(--line);
  font-size: 15px;
}
.dot.filled {
  color: var(--amber);
}
.comment {
  flex: 1 1 260px;
  min-width: 200px;
  font-size: 13.5px;
  line-height: 1.5;
  color: var(--ink);
  margin: 0;
}
.badge {
  padding: 4px 12px;
  border-radius: var(--adm-radius-sm);
  font-size: 11px;
  font-weight: 700;
  font-family: var(--mono);
  text-transform: uppercase;
  letter-spacing: 0.02em;
  background: var(--admin-bg);
  border: 1px solid var(--line);
  flex: none;
}
.badge.approved {
  background: rgba(93, 111, 143, 0.16);
  color: #8290a8;
  border-color: rgba(29, 52, 102, 0.2);
}
.badge.pending {
  background: rgba(255, 159, 10, 0.16);
  color: #ffc766;
  border-color: rgba(138, 97, 0, 0.2);
}
.badge.rejected {
  background: rgba(255, 69, 58, 0.16);
  color: #ff7b72;
  border-color: rgba(179, 38, 30, 0.2);
}
.actions {
  display: flex;
  gap: 8px;
  flex: none;
  margin-left: auto;
}
.act {
  border: 1px solid var(--line);
  background: var(--card);
  border-radius: var(--adm-radius-sm);
  padding: 7px 12px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  color: var(--ink);
  transition:
    background 0.15s ease,
    opacity 0.15s ease;
}
.act:disabled {
  opacity: 0.5;
  cursor: default;
}
.act.approve:hover:not(:disabled) {
  background: rgba(93, 111, 143, 0.16);
  border-color: rgba(29, 52, 102, 0.3);
}
.act.reject:hover:not(:disabled) {
  background: rgba(255, 159, 10, 0.16);
  border-color: rgba(138, 97, 0, 0.3);
}
.act.delete:hover:not(:disabled) {
  background: rgba(255, 69, 58, 0.16);
  border-color: rgba(179, 38, 30, 0.3);
}

@media (max-width: 640px) {
  .review-row {
    padding: 16px 18px;
  }
  .actions {
    margin-left: 0;
    width: 100%;
  }
}
</style>

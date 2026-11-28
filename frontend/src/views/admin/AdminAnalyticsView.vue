<script setup>
// Statistiques (28/11/2026, demande du CEO) : visites du site, connexions,
// inscriptions, paniers abandonnés et e-mails des comptes, sur 30 jours.
// Données : GET /api/admin/analytics (AdminAnalyticsController côté backend),
// enregistrées par AnalyticsRecorder — sans cookie, visiteurs anonymisés.
import { ref, computed, onMounted } from 'vue'
import { api } from '@/api/client'
import AdminLayout from '@/components/admin/AdminLayout.vue'

const data = ref(null)
const loading = ref(true)
const error = ref(null)
const search = ref('')
const copied = ref('')

const PLAN_LABELS = { starter: 'Starter', pro: 'Pro', 'pro-annuel': 'Pro Annuel' }
const METHOD_LABELS = { email: 'E-mail', google: 'Google', apple: 'Apple' }

onMounted(async () => {
  try {
    data.value = await api.get('/api/admin/analytics')
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
})

const fmt = (n) => new Intl.NumberFormat('fr-FR').format(n ?? 0)
const dateLabel = (iso) => (iso ? new Date(iso.replace(' ', 'T')).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' }) : '—')
const dateTimeLabel = (iso) =>
  iso ? new Date(iso.replace(' ', 'T')).toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—'
const shortDay = (iso) => new Date(iso + 'T00:00:00').toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })

// Actif dans les 7 derniers jours : pastille verte.
const isRecent = (iso) => !!iso && Date.now() - new Date(iso.replace(' ', 'T')).getTime() < 7 * 86400000

const conversion = computed(() => {
  const k = data.value?.kpis
  if (!k || !k.checkoutsStarted) return null
  return Math.round((k.checkoutsCompleted / k.checkoutsStarted) * 100)
})

// --- Graphique des visites : courbe des pages vues + visiteurs uniques.
const W = 640
const H = 200
const PAD = { l: 34, r: 10, t: 12, b: 26 }
const chart = computed(() => {
  const days = data.value?.daily ?? []
  if (!days.length) return null
  const max = Math.max(4, ...days.map((d) => d.views))
  const step = (W - PAD.l - PAD.r) / Math.max(1, days.length - 1)
  const x = (i) => PAD.l + i * step
  const y = (v) => PAD.t + (H - PAD.t - PAD.b) * (1 - v / max)
  const line = (key) => days.map((d, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(d[key]).toFixed(1)}`).join(' ')
  const area = `${line('views')} L${x(days.length - 1).toFixed(1)},${y(0)} L${x(0).toFixed(1)},${y(0)} Z`
  const ticks = [0, Math.round(max / 2), max]
  const labels = days.map((d, i) => ({ i, x: x(i), text: shortDay(d.date) })).filter((l) => l.i % 7 === 0 || l.i === days.length - 1)
  return { views: line('views'), visitors: line('visitors'), area, ticks: ticks.map((t) => ({ v: t, y: y(t) })), labels, x0: PAD.l, x1: W - PAD.r }
})

// --- Petites barres : connexions et inscriptions par jour.
const bars = computed(() => {
  const days = data.value?.daily ?? []
  const max = Math.max(2, ...days.map((d) => Math.max(d.logins, d.signups)))
  return days.map((d) => ({ date: d.date, logins: d.logins, signups: d.signups, hL: (d.logins / max) * 100, hS: (d.signups / max) * 100 }))
})

const filteredUsers = computed(() => {
  const q = search.value.trim().toLowerCase()
  const list = data.value?.users ?? []
  if (!q) return list
  return list.filter((u) => `${u.email} ${u.firstName} ${u.lastName}`.toLowerCase().includes(q))
})

async function copyEmails(list, key) {
  const text = list.map((u) => u.email).join(', ')
  try {
    await navigator.clipboard.writeText(text)
    copied.value = key
    setTimeout(() => (copied.value = ''), 2000)
  } catch {
    window.prompt('Copie les e-mails :', text)
  }
}

function exportCsv() {
  const rows = [['E-mail', 'Prénom', 'Nom', 'Inscrit le', 'Abonnement']]
  for (const u of filteredUsers.value) rows.push([u.email, u.firstName, u.lastName, u.createdAt, u.plan ?? ''])
  const csv = rows.map((r) => r.map((c) => `"${String(c ?? '').replace(/"/g, '""')}"`).join(';')).join('\n')
  const blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = `tennly-comptes-${new Date().toISOString().slice(0, 10)}.csv`
  a.click()
  URL.revokeObjectURL(a.href)
}
</script>

<template>
  <AdminLayout>
    <div class="head">
      <h1>Statistiques</h1>
      <p class="sub">Visites, connexions, paniers et comptes · 30 derniers jours</p>
    </div>

    <p v-if="loading">Chargement…</p>
    <p v-else-if="error" class="err">Impossible de charger les statistiques.</p>

    <template v-else-if="data">
      <!-- Chiffres clés -->
      <section class="kpis">
        <div class="card kpi">
          <span class="k-label">Visiteurs (7 j)</span>
          <strong>{{ fmt(data.kpis.visitors7) }}</strong>
          <span class="k-foot">{{ fmt(data.kpis.views7) }} pages vues</span>
        </div>
        <div class="card kpi">
          <span class="k-label">Connexions (7 j)</span>
          <strong>{{ fmt(data.kpis.logins7) }}</strong>
          <span class="k-foot">e-mail, Google, Apple</span>
        </div>
        <div class="card kpi">
          <span class="k-label">Inscriptions (7 j)</span>
          <strong>{{ fmt(data.kpis.signups7) }}</strong>
          <span class="k-foot">{{ fmt(data.kpis.usersTotal) }} comptes au total</span>
        </div>
        <div class="card kpi">
          <span class="k-label">Paniers (30 j)</span>
          <strong>{{ fmt(data.kpis.checkoutsCompleted) }} / {{ fmt(data.kpis.checkoutsStarted) }}</strong>
          <span class="k-foot">payés / démarrés{{ conversion !== null ? ` · ${conversion} %` : '' }}</span>
        </div>
        <div class="card kpi warn">
          <span class="k-label">Paniers abandonnés</span>
          <strong>{{ fmt(data.kpis.checkoutsAbandoned) }}</strong>
          <span class="k-foot">à relancer (30 j)</span>
        </div>
      </section>

      <!-- Visites par jour -->
      <section class="card block">
        <div class="block-head">
          <h3>Visites par jour</h3>
          <div class="legend">
            <span><i class="dot views"></i>Pages vues</span>
            <span><i class="dot visitors"></i>Visiteurs uniques</span>
          </div>
        </div>
        <svg v-if="chart" :viewBox="`0 0 ${W} ${H}`" class="chart" role="img" aria-label="Visites par jour sur 30 jours">
          <g v-for="t in chart.ticks" :key="t.v">
            <line :x1="chart.x0" :x2="chart.x1" :y1="t.y" :y2="t.y" class="grid" />
            <text :x="chart.x0 - 6" :y="t.y + 3" class="axis" text-anchor="end">{{ t.v }}</text>
          </g>
          <path :d="chart.area" class="area" />
          <path :d="chart.views" class="line views" />
          <path :d="chart.visitors" class="line visitors" />
          <text v-for="l in chart.labels" :key="l.i" :x="l.x" :y="H - 8" class="axis" text-anchor="middle">{{ l.text }}</text>
        </svg>
        <p class="note">Comptage sans cookie : un visiteur = une personne par jour. Les robots et les pages admin ne sont pas comptés.</p>
      </section>

      <div class="grid2">
        <!-- Connexions et inscriptions -->
        <section class="card block">
          <div class="block-head">
            <h3>Connexions et inscriptions</h3>
            <div class="legend">
              <span><i class="dot logins"></i>Connexions</span>
              <span><i class="dot signups"></i>Inscriptions</span>
            </div>
          </div>
          <div class="bars">
            <div v-for="b in bars" :key="b.date" class="bar-col" :title="`${shortDay(b.date)} : ${b.logins} connexion(s), ${b.signups} inscription(s)`">
              <span class="bar logins" :style="{ height: b.hL + '%' }"></span>
              <span class="bar signups" :style="{ height: b.hS + '%' }"></span>
            </div>
          </div>
          <ul v-if="data.loginMethods.length" class="mini">
            <li v-for="m in data.loginMethods" :key="m.method">
              <span>{{ METHOD_LABELS[m.method] ?? m.method }}</span><b>{{ fmt(m.count) }}</b>
            </li>
          </ul>
          <p v-else class="note">Aucune connexion enregistrée pour l'instant.</p>
        </section>

        <!-- Pages et sources -->
        <section class="card block">
          <h3>Pages les plus vues</h3>
          <ul v-if="data.topPages.length" class="mini">
            <li v-for="p in data.topPages" :key="p.path"><span class="mono">{{ p.path }}</span><b>{{ fmt(p.views) }}</b></li>
          </ul>
          <p v-else class="note">Pas encore de visites enregistrées.</p>
          <h3 class="mt">D'où viennent les visiteurs</h3>
          <ul v-if="data.topReferrers.length" class="mini">
            <li v-for="r in data.topReferrers" :key="r.source"><span>{{ r.source }}</span><b>{{ fmt(r.views) }}</b></li>
          </ul>
          <p v-else class="note">Pas encore de données.</p>
        </section>
      </div>

      <!-- Comptes créateurs -->
      <section class="card block">
        <div class="block-head">
          <h3>Créateurs de contenu ({{ data.creators?.length ?? 0 }})</h3>
        </div>
        <p class="note">Comptes avec accès offert, sans droits admin. Connexions, jours d'activité et pages vues sur 30 jours.</p>
        <div v-if="data.creators?.length" class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Créateur</th><th>Connexions</th><th>Jours actifs</th><th>Pages vues</th><th>Dernière visite</th><th>Accès jusqu'au</th></tr>
            </thead>
            <tbody>
              <tr v-for="c in data.creators" :key="c.email">
                <td>
                  <div class="who-name">{{ c.firstName }} {{ c.lastName }}</div>
                  <a :href="`mailto:${c.email}`">{{ c.email }}</a>
                </td>
                <td>{{ fmt(c.logins) }}</td>
                <td>{{ fmt(c.activeDays) }}</td>
                <td>{{ fmt(c.pageViews) }}</td>
                <td>
                  <span class="pill" :class="{ on: isRecent(c.lastSeen) }">{{ c.lastSeen ? dateTimeLabel(c.lastSeen) : 'Jamais' }}</span>
                </td>
                <td>{{ c.accessUntil ? dateLabel(c.accessUntil) : 'Illimité' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="empty">Aucun compte créateur pour l'instant.</p>
      </section>

      <!-- Paniers abandonnés -->
      <section class="card block">
        <div class="block-head">
          <h3>Paniers abandonnés</h3>
          <button v-if="data.abandonedCheckouts.length" class="btn" @click="copyEmails(data.abandonedCheckouts, 'abandoned')">
            {{ copied === 'abandoned' ? 'Copié !' : 'Copier les e-mails' }}
          </button>
        </div>
        <p class="note">Comptes qui ont ouvert le paiement Whop sans le terminer (depuis plus d'une heure) et qui n'ont pas d'abonnement actif.</p>
        <table v-if="data.abandonedCheckouts.length" class="table">
          <thead><tr><th>Nom</th><th>E-mail</th><th>Formule</th><th>Essais</th><th>Dernier essai</th></tr></thead>
          <tbody>
            <tr v-for="a in data.abandonedCheckouts" :key="a.email + a.planCode">
              <td>{{ a.firstName }} {{ a.lastName }}</td>
              <td><a :href="`mailto:${a.email}`">{{ a.email }}</a></td>
              <td>{{ PLAN_LABELS[a.planCode] ?? a.planCode }}</td>
              <td>{{ a.attempts }}</td>
              <td>{{ dateTimeLabel(a.lastAttemptAt) }}</td>
            </tr>
          </tbody>
        </table>
        <p v-else class="empty">Aucun panier abandonné sur 30 jours.</p>
      </section>

      <!-- Tous les comptes -->
      <section class="card block">
        <div class="block-head">
          <h3>Comptes inscrits ({{ fmt(filteredUsers.length) }})</h3>
          <div class="actions">
            <input v-model="search" type="search" placeholder="Rechercher un nom ou un e-mail" />
            <button class="btn" @click="copyEmails(filteredUsers, 'users')">{{ copied === 'users' ? 'Copié !' : 'Copier les e-mails' }}</button>
            <button class="btn" @click="exportCsv">Exporter (CSV)</button>
          </div>
        </div>
        <p class="note">Pour un e-mail commercial, n'écrire qu'aux personnes qui l'ont accepté (RGPD).</p>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Nom</th><th>E-mail</th><th>Inscrit le</th><th>Abonnement</th></tr></thead>
            <tbody>
              <tr v-for="u in filteredUsers" :key="u.email">
                <td>{{ u.firstName }} {{ u.lastName }}</td>
                <td><a :href="`mailto:${u.email}`">{{ u.email }}</a></td>
                <td>{{ dateLabel(u.createdAt) }}</td>
                <td><span class="pill" :class="{ on: u.plan }">{{ u.plan ?? 'Aucun' }}</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </AdminLayout>
</template>

<style scoped>
.head { margin: 10px 4px 20px; }
h1 { font-size: 26px; font-weight: 700; margin: 0; }
.sub { color: var(--grey); margin: 4px 0 0; }
.err { color: var(--red); }
h3 { font-size: 15px; font-weight: 700; margin: 0 0 10px; }
.mt { margin-top: 18px; }

.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 14px; }
.kpi { display: flex; flex-direction: column; gap: 4px; padding: 16px; }
.kpi strong { font-size: 26px; font-weight: 700; color: var(--ink); }
.k-label { font-size: 12px; color: var(--grey); text-transform: uppercase; letter-spacing: 0.04em; }
.k-foot { font-size: 12px; color: var(--grey); }
.kpi.warn strong { color: #c2410c; }

.block { padding: 18px; margin-bottom: 14px; }
.block-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 8px; }
.block-head h3 { margin: 0; }
.legend { display: flex; gap: 14px; font-size: 12px; color: var(--grey); }
.dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 6px; vertical-align: middle; }
.dot.views, .dot.logins { background: var(--blue); }
.dot.visitors, .dot.signups { background: #12a150; }
.note { font-size: 12.5px; color: var(--grey); margin: 6px 0 10px; }
.empty { color: var(--grey); margin: 8px 0 0; }

.chart { width: 100%; height: auto; display: block; }
.grid { stroke: var(--line); stroke-width: 1; }
.axis { fill: var(--grey); font-size: 10px; }
.area { fill: var(--blue); opacity: 0.08; }
.line { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.line.views { stroke: var(--blue); }
.line.visitors { stroke: #12a150; }

.grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; }
.grid2 .block { margin-bottom: 14px; }
.bars { display: flex; align-items: flex-end; gap: 2px; height: 110px; padding: 6px 0; border-bottom: 1px solid var(--line); margin-bottom: 12px; }
.bar-col { flex: 1; display: flex; align-items: flex-end; gap: 1px; height: 100%; }
.bar { flex: 1; border-radius: 2px 2px 0 0; min-height: 0; }
.bar.logins { background: var(--blue); }
.bar.signups { background: #12a150; }

.mini { list-style: none; margin: 0; padding: 0; }
.mini li { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid var(--line); font-size: 13.5px; }
.mini li:last-child { border-bottom: 0; }
.mono { font-family: var(--mono, ui-monospace, monospace); font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.actions input { border: 1px solid var(--line); background: var(--admin-bg, transparent); color: var(--ink); border-radius: 8px; padding: 7px 10px; font: inherit; font-size: 13px; min-width: 220px; }
.btn { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 8px; padding: 7px 12px; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn:hover { border-color: var(--blue); }

.table-wrap { max-height: 520px; overflow: auto; }
.table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.table th { text-align: left; font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.04em; color: var(--grey); padding: 8px 10px; border-bottom: 1px solid var(--line); position: sticky; top: 0; background: var(--card); }
.table td { padding: 9px 10px; border-bottom: 1px solid var(--line); }
.table a { color: var(--blue); text-decoration: none; }
.who-name { font-weight: 600; }
.pill { font-size: 12px; padding: 2px 8px; border-radius: 999px; border: 1px solid var(--line); color: var(--grey); }
.pill.on { color: #12a150; border-color: rgba(18, 161, 80, 0.35); background: rgba(18, 161, 80, 0.08); }

@media (max-width: 640px) {
  .actions input { min-width: 0; flex: 1; }
  .table th:nth-child(3), .table td:nth-child(3) { display: none; }
}
</style>

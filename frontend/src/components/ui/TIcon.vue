<script setup>
// Jeu d'icônes Tennly : tracés 24×24, trait 1,75, bouts arrondis. Remplace
// les emoji et glyphes Unicode qui servaient d'icônes.
defineProps({
  name: { type: String, required: true },
  size: { type: Number, default: 16 },
})

const PATHS = {
  lock: 'M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  cross: 'M6.5 6.5l11 11M17.5 6.5l-11 11',
  alert: 'M12 4l9 16H3zM12 10v4.5M12 17.2v.1',
  'arrow-right': 'M5 12h14M13 6l6 6-6 6',
  'arrow-left': 'M19 12H5M11 6l-6 6 6 6',
  external: 'M14 5h5v5M19 5l-8 8M17 14v5H5V7h5',
  search: 'M10.5 4a6.5 6.5 0 1 1 0 13 6.5 6.5 0 0 1 0-13zM15.5 15.5L20 20',
  'chevron-down': 'M6 9l6 6 6-6',
  grid: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
  feed: 'M5 5h14M5 10h14M5 15h9M5 20h6',
  chart: 'M4 20h16M7 16v-5M12 16V7M17 16v-8',
  info: 'M12 3a9 9 0 1 1 0 18 9 9 0 0 1 0-18zM12 11v5.5M12 7.8v.1',
  star: 'M12 4l2.4 5 5.4.6-4 3.7 1.1 5.3L12 16l-4.9 2.6 1.1-5.3-4-3.7 5.4-.6z',
}
</script>

<template>
  <svg
    class="t-icon"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.75"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path :d="PATHS[name]" />
  </svg>
</template>

<style scoped>
.t-icon {
  flex: none;
  display: inline-block;
  vertical-align: -0.15em;
}
</style>

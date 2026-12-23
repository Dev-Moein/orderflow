<script setup lang="ts">
withDefaults(
  defineProps<{
    rows?: number
    ariaLabel?: string
  }>(),
  {
    rows: 5,
    ariaLabel: undefined,
  },
)
</script>

<template>
  <div
    aria-busy="true"
    :aria-label="ariaLabel"
    class="rounded-xl border border-line bg-surface-card p-5 space-y-3 shadow-sm"
  >
    <div
      v-for="row in rows"
      :key="row"
      class="h-11 rounded-lg bg-surface-subtle animate-pulse"
    ></div>
  </div>
</template>

<script setup lang="ts">
defineProps<{
  title?: string
  description: string
}>()
</script>

<template>
  <div class="rounded-xl border border-line bg-surface-card p-10 text-center shadow-sm space-y-3">
    <h2 v-if="title" class="text-base font-semibold text-ink-primary">
      {{ title }}
    </h2>
    <p class="text-sm text-ink-secondary">
      {{ description }}
    </p>
    <div v-if="$slots.actions" class="pt-1 flex justify-center">
      <slot name="actions" />
    </div>
  </div>
</template>

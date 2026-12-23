<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    label: string
    variant?: 'success' | 'warning' | 'neutral' | 'danger' | 'info'
  }>(),
  {
    variant: 'neutral',
  },
)

const variantClass = computed(() => {
  switch (props.variant) {
    case 'success':
      return 'border-emerald-200 bg-emerald-50 text-emerald-700'
    case 'warning':
      return 'border-amber-200 bg-amber-50 text-amber-800'
    case 'danger':
      return 'border-red-200 bg-red-50 text-red-700'
    case 'info':
      return 'border-primary-200 bg-primary-50 text-primary-700'
    default:
      return 'border-line bg-surface-subtle text-ink-secondary'
  }
})
</script>

<template>
  <span
    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
    :class="variantClass"
  >
    {{ label }}
  </span>
</template>

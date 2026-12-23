<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    padding?: 'none' | 'sm' | 'md' | 'lg'
  }>(),
  {
    padding: 'md',
  },
)

const paddingClass = computed(() => {
  switch (props.padding) {
    case 'none':
      return ''
    case 'sm':
      return 'p-4'
    case 'lg':
      return 'p-6 sm:p-8'
    default:
      return 'p-5'
  }
})
</script>

<template>
  <div
    class="rounded-xl border border-line bg-surface-card shadow-sm"
    :class="paddingClass"
  >
    <slot />
  </div>
</template>

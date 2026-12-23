<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'danger' | 'ghost'
    size?: 'sm' | 'md'
    type?: 'button' | 'submit' | 'reset'
    disabled?: boolean
  }>(),
  {
    variant: 'primary',
    size: 'md',
    type: 'button',
    disabled: false,
  },
)

const variantClass = computed(() => {
  switch (props.variant) {
    case 'secondary':
      return 'border border-line-strong bg-surface-card text-ink-primary hover:bg-surface-subtle shadow-sm'
    case 'danger':
      return 'bg-red-600 text-white hover:bg-red-700 shadow-sm focus-visible:ring-red-500'
    case 'ghost':
      return 'text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
    default:
      return 'bg-primary-600 text-white hover:bg-primary-700 shadow-sm'
  }
})

const sizeClass = computed(() =>
  props.size === 'sm' ? 'px-3 py-1.5 text-xs rounded-lg' : 'px-4 py-2.5 text-sm rounded-lg',
)
</script>

<template>
  <button
    :type="type"
    :disabled="disabled"
    class="inline-flex items-center justify-center gap-2 font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:opacity-50 disabled:cursor-not-allowed"
    :class="[variantClass, sizeClass]"
  >
    <slot />
  </button>
</template>

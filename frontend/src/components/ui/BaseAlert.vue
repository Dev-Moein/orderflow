<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    variant?: 'error' | 'success' | 'warning'
    dismissible?: boolean
    dismissLabel?: string
  }>(),
  {
    variant: 'error',
    dismissible: false,
    dismissLabel: '×',
  },
)

defineEmits<{
  dismiss: []
}>()

const role = computed(() => (props.variant === 'success' ? 'status' : 'alert'))

const containerClass = computed(() => {
  switch (props.variant) {
    case 'success':
      return 'border-emerald-200 bg-emerald-50 text-emerald-800'
    case 'warning':
      return 'border-amber-200 bg-amber-50 text-amber-900'
    default:
      return 'border-red-200 bg-red-50 text-red-800'
  }
})
</script>

<template>
  <div
    :role="role"
    class="rounded-xl border px-4 py-3 text-sm flex items-start justify-between gap-3"
    :class="containerClass"
  >
    <div class="min-w-0 flex-1 leading-relaxed">
      <slot />
    </div>

    <div class="flex items-center gap-2 shrink-0">
      <slot name="actions" />
      <button
        v-if="dismissible"
        type="button"
        class="rounded-md px-2 py-0.5 text-xs font-medium opacity-80 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
        :aria-label="dismissLabel"
        @click="$emit('dismiss')"
      >
        {{ dismissLabel }}
      </button>
    </div>
  </div>
</template>

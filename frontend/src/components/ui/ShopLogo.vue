<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = withDefaults(
  defineProps<{
    logoUrl?: string | null
    shopName?: string | null
    size?: 'sm' | 'md' | 'lg'
  }>(),
  {
    logoUrl: null,
    shopName: null,
    size: 'sm',
  },
)

const hasImageError = ref(false)

watch(
  () => props.logoUrl,
  () => {
    hasImageError.value = false
  },
)

const showImage = computed(() => Boolean(props.logoUrl && !hasImageError.value))

const initialChar = computed(() => {
  const trimmed = props.shopName?.trim()
  if (!trimmed) {
    return 'ف'
  }
  return Array.from(trimmed)[0] ?? 'ف'
})

const sizeClasses = computed(() => {
  switch (props.size) {
    case 'lg':
      return 'h-24 w-24 rounded-2xl p-2 text-2xl'
    case 'md':
      return 'h-12 w-12 rounded-xl p-1 text-base'
    default:
      return 'h-8 w-8 rounded-lg p-0.5 text-xs'
  }
})
</script>

<template>
  <div
    class="inline-flex shrink-0 items-center justify-center overflow-hidden border transition-colors"
    :class="[
      sizeClasses,
      showImage
        ? 'border-line bg-surface-subtle/70'
        : 'border-primary-200 bg-primary-50 text-primary-700 font-bold',
    ]"
  >
    <img
      v-if="showImage"
      :src="logoUrl!"
      :alt="shopName || 'Shop logo'"
      class="h-full w-full object-contain"
      @error="hasImageError = true"
    />
    <span v-else aria-hidden="true">{{ initialChar }}</span>
  </div>
</template>

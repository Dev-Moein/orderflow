<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <div class="min-h-screen bg-charcoal-950 text-charcoal-100 flex flex-col justify-center px-4 py-8 sm:px-6">
    <div class="mx-auto w-full max-w-md">
      <div class="mb-8 text-center">
        <div class="inline-flex items-center gap-2.5 mb-3">
          <span class="h-3 w-3 rounded-sm bg-accent-500"></span>
          <span class="text-xl font-bold tracking-tight text-white">{{ t('app.name') }}</span>
        </div>
        <p class="text-sm text-charcoal-400">{{ t('app.tagline') }}</p>
      </div>

      <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 sm:p-8 shadow-xl">
        <slot />
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <main class="min-h-screen flex items-center justify-center p-6 bg-charcoal-950 text-charcoal-100">
    <div class="max-w-md w-full rounded-xl border border-charcoal-800 bg-charcoal-900 p-8 shadow-lg text-start">
      <div class="inline-flex items-center gap-2 rounded-full bg-accent-500/10 px-3 py-1 text-xs font-medium text-accent-400 border border-accent-500/20 mb-4">
        <span class="h-2 w-2 rounded-full bg-accent-500"></span>
        <span>Milestone 1</span>
      </div>
      <h1 class="text-2xl font-bold text-white mb-2">{{ t('app.name') }}</h1>
      <p class="text-sm text-charcoal-300 leading-relaxed mb-6">{{ t('app.tagline') }}</p>
      <div class="rounded-lg bg-charcoal-800/70 border border-charcoal-700 px-4 py-3 text-sm text-accent-300">
        {{ t('app.status') }}
      </div>
    </div>
  </main>
</template>

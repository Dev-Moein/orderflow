<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <div class="min-h-screen bg-surface-canvas text-ink-primary flex flex-col justify-center px-4 py-10 sm:px-6">
    <div class="mx-auto w-full max-w-md">
      <div class="mb-7 text-center">
        <div class="inline-flex items-center gap-2.5 mb-2.5">
          <span
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-primary-600 text-white text-sm font-bold shadow-sm"
            aria-hidden="true"
          >
            O
          </span>
          <span class="text-xl font-bold tracking-tight text-ink-primary">{{ t('app.name') }}</span>
        </div>
        <p class="text-sm text-ink-secondary">{{ t('app.tagline') }}</p>
      </div>

      <div class="rounded-2xl border border-line bg-surface-card p-6 sm:p-8 shadow-sm">
        <slot />
      </div>
    </div>
  </div>
</template>

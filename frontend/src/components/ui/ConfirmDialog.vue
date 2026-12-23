<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { handleDialogTabKey } from '../../utils/focusTrap'
import BaseAlert from './BaseAlert.vue'
import BaseButton from './BaseButton.vue'

const props = withDefaults(
  defineProps<{
    open: boolean
    title: string
    description?: string
    titleId: string
    descriptionId?: string
    busy?: boolean
    confirmLabel: string
    cancelLabel: string
    confirmVariant?: 'primary' | 'danger'
    error?: string | null
  }>(),
  {
    description: undefined,
    descriptionId: undefined,
    busy: false,
    confirmVariant: 'primary',
    error: null,
  },
)

const emit = defineEmits<{
  close: []
  confirm: []
}>()

const panelRef = ref<HTMLElement | null>(null)
const cancelBtnRef = ref<InstanceType<typeof BaseButton> | null>(null)
let previouslyFocused: HTMLElement | null = null

function handleKeydown(event: KeyboardEvent): void {
  if (!props.open) {
    return
  }

  if (event.key === 'Escape' && !props.busy) {
    emit('close')
    return
  }

  handleDialogTabKey(event, panelRef.value)
}

function handleBackdropClick(): void {
  if (!props.busy) {
    emit('close')
  }
}

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen) {
      previouslyFocused =
        document.activeElement instanceof HTMLElement ? document.activeElement : null
      await nextTick()
      const cancelEl = cancelBtnRef.value?.$el as HTMLElement | undefined
      cancelEl?.focus()
    } else if (previouslyFocused) {
      previouslyFocused.focus()
      previouslyFocused = null
    }
  },
)

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-[1px] flex items-center justify-center p-4"
    @click.self="handleBackdropClick"
  >
    <div
      ref="panelRef"
      role="dialog"
      aria-modal="true"
      :aria-labelledby="titleId"
      :aria-describedby="descriptionId"
      class="w-full max-w-md rounded-2xl border border-line bg-surface-card p-6 shadow-xl space-y-4 text-start"
    >
      <h2 :id="titleId" class="text-lg font-semibold text-ink-primary">
        {{ title }}
      </h2>

      <p v-if="description" :id="descriptionId" class="text-sm text-ink-secondary leading-relaxed">
        {{ description }}
      </p>

      <slot name="body" />

      <BaseAlert v-if="error" variant="error">
        {{ error }}
      </BaseAlert>

      <div class="flex items-center justify-end gap-3 pt-2">
        <BaseButton
          ref="cancelBtnRef"
          variant="secondary"
          size="sm"
          :disabled="busy"
          @click="emit('close')"
        >
          {{ cancelLabel }}
        </BaseButton>
        <BaseButton
          :variant="confirmVariant"
          size="sm"
          :disabled="busy"
          @click="emit('confirm')"
        >
          {{ confirmLabel }}
        </BaseButton>
      </div>
    </div>
  </div>
</template>

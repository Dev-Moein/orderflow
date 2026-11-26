<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { OrderStatus } from '../types/order'
import { getOrderStatusBadgeClass, getOrderStatusLabelKey } from '../utils/orderStatus'

const props = defineProps<{
  status: OrderStatus
}>()

const { t } = useI18n()

const label = computed(() => t(getOrderStatusLabelKey(props.status)))
const badgeClass = computed(() => getOrderStatusBadgeClass(props.status))
</script>

<template>
  <span
    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
    :class="badgeClass"
  >
    {{ label }}
  </span>
</template>

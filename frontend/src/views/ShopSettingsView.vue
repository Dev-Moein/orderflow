<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import LoadingSkeleton from '../components/ui/LoadingSkeleton.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import ShopLogo from '../components/ui/ShopLogo.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import {
  deleteShopLogo,
  getShop,
  updateShop,
  uploadShopLogo,
} from '../services/shop'
import { useAuthStore } from '../stores/auth'
import type { Shop } from '../types/auth'
import { extractApiErrors } from '../utils/authForm'
import { validateShopLogoFile } from '../utils/shopLogo'

const { t } = useI18n()
const authStore = useAuthStore()

const shop = ref<Shop | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const loadError = ref<string | null>(null)

const form = reactive({
  name: '',
  description: '',
})
const fieldErrors = reactive<Record<string, string>>({})
const infoError = ref<string | null>(null)
const infoSuccess = ref<string | null>(null)
const isSavingInfo = ref(false)

const fileInputRef = ref<HTMLInputElement | null>(null)
const localPreviewUrl = ref<string | null>(null)
const isUploadingLogo = ref(false)
const isDeletingLogo = ref(false)
const logoError = ref<string | null>(null)
const logoSuccess = ref<string | null>(null)

let activeRequestId = 0
let activeAbortController: AbortController | null = null

const displayedLogoUrl = computed(
  () => localPreviewUrl.value ?? shop.value?.logo_url ?? null,
)

const isLogoBusy = computed(() => isUploadingLogo.value || isDeletingLogo.value)

function revokeLocalPreview(): void {
  if (localPreviewUrl.value) {
    URL.revokeObjectURL(localPreviewUrl.value)
    localPreviewUrl.value = null
  }
}

function clearInfoErrors(): void {
  infoError.value = null
  for (const key of Object.keys(fieldErrors)) {
    delete fieldErrors[key]
  }
}

function clearFieldError(field: string): void {
  delete fieldErrors[field]
}

function applyShopData(nextShop: Shop): void {
  shop.value = nextShop
  form.name = nextShop.name
  form.description = nextShop.description ?? ''
  authStore.updateShop(nextShop)
}

async function loadShop(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller
  const requestId = ++activeRequestId

  isLoading.value = true
  loadError.value = null

  try {
    const response = await getShop({ signal: controller.signal })
    if (requestId !== activeRequestId) {
      return
    }

    if (response?.shop) {
      applyShopData(response.shop)
    }
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error)) {
      const status = error.response?.status
      if (status === 401) {
        return
      }
      if (status === 403) {
        loadError.value = t('shopSettings.forbidden')
        hasLoaded.value = true
        return
      }
      if (!error.response) {
        loadError.value = t('errors.network')
        hasLoaded.value = true
        return
      }
    }

    loadError.value = t('shopSettings.loadError')
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

async function handleSaveInfo(): Promise<void> {
  if (isSavingInfo.value || !shop.value) {
    return
  }

  clearInfoErrors()
  infoSuccess.value = null

  const trimmedName = form.name.trim()
  const trimmedDescription = form.description.trim()

  if (!trimmedName) {
    fieldErrors.name = t('validation.required')
    return
  }
  if (trimmedName.length > 255) {
    fieldErrors.name = t('orders.validation.nameMax')
    return
  }
  if (trimmedDescription.length > 255) {
    fieldErrors.description = t('orders.validation.notesMax')
    return
  }

  isSavingInfo.value = true

  try {
    const response = await updateShop({
      name: trimmedName,
      description: trimmedDescription !== '' ? trimmedDescription : null,
    })
    if (response?.shop) {
      applyShopData(response.shop)
    }
    infoSuccess.value = t('shopSettings.infoSaved')
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status
      if (status === 401) {
        return
      }
      if (status === 403) {
        infoError.value = t('shopSettings.forbidden')
        return
      }
      if (status === 422 || status === 429 || !error.response) {
        const parsed = extractApiErrors(error, t, ['name', 'description'])
        infoError.value = parsed.general
        Object.assign(fieldErrors, parsed.fields)
        return
      }
    }
    infoError.value = t('shopSettings.infoSaveFailed')
  } finally {
    isSavingInfo.value = false
  }
}

function triggerFilePicker(): void {
  if (isLogoBusy.value) {
    return
  }
  fileInputRef.value?.click()
}

async function handleLogoFileChange(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0] ?? null
  input.value = ''

  if (!file || isLogoBusy.value) {
    return
  }

  logoError.value = null
  logoSuccess.value = null

  const clientValidation = validateShopLogoFile(file)
  if (clientValidation === 'invalidType') {
    logoError.value = t('shopSettings.logoInvalidType')
    return
  }
  if (clientValidation === 'tooLarge') {
    logoError.value = t('shopSettings.logoTooLarge')
    return
  }

  revokeLocalPreview()
  localPreviewUrl.value = URL.createObjectURL(file)
  isUploadingLogo.value = true

  try {
    const response = await uploadShopLogo(file)
    if (response?.shop) {
      applyShopData(response.shop)
    }
    logoSuccess.value = t('shopSettings.logoUploaded')
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status
      if (status === 401) {
        return
      }
      if (status === 413) {
        logoError.value = t('shopSettings.logoUploadTooLargeServer')
        return
      }
      if (status === 403) {
        logoError.value = t('shopSettings.forbidden')
        return
      }
      if (status === 422 || status === 429 || !error.response) {
        const parsed = extractApiErrors(error, t, ['logo'])
        logoError.value =
          parsed.fields.logo ?? parsed.general ?? t('shopSettings.logoUploadFailed')
        return
      }
    }
    logoError.value = t('shopSettings.logoUploadFailed')
  } finally {
    revokeLocalPreview()
    isUploadingLogo.value = false
  }
}

async function handleDeleteLogo(): Promise<void> {
  if (isLogoBusy.value || !shop.value?.logo_url) {
    return
  }

  logoError.value = null
  logoSuccess.value = null
  isDeletingLogo.value = true

  try {
    const response = await deleteShopLogo()
    if (response?.shop) {
      applyShopData(response.shop)
    }
    logoSuccess.value = t('shopSettings.logoDeleted')
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status
      if (status === 401) {
        return
      }
      if (status === 403) {
        logoError.value = t('shopSettings.forbidden')
        return
      }
      if (!error.response) {
        logoError.value = t('errors.network')
        return
      }
    }
    logoError.value = t('shopSettings.logoDeleteFailed')
  } finally {
    isDeletingLogo.value = false
  }
}

watch(
  () => authStore.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated && !hasLoaded.value) {
      void loadShop()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  activeRequestId++
  activeAbortController?.abort()
  activeAbortController = null
  revokeLocalPreview()
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-3xl space-y-6">
      <PageHeader
        :title="t('shopSettings.title')"
        :subtitle="t('shopSettings.subtitle')"
      />

      <!-- Loading -->
      <BaseCard v-if="isLoading && !hasLoaded" aria-busy="true" class="space-y-4">
        <p class="text-sm text-ink-secondary">
          {{ t('shopSettings.loading') }}
        </p>
        <LoadingSkeleton :rows="4" />
      </BaseCard>

      <!-- Load Error -->
      <BaseAlert v-else-if="loadError" variant="error">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <span>{{ loadError }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="self-start sm:self-auto"
            @click="loadShop"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </div>
      </BaseAlert>

      <template v-else-if="shop">
        <!-- Shop Logo Card -->
        <BaseCard padding="md" class="space-y-4">
          <div class="space-y-1">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('shopSettings.logoSection') }}
            </h2>
            <p class="text-xs text-ink-secondary leading-relaxed">
              {{ t('shopSettings.logoDescription') }}
            </p>
          </div>

          <BaseAlert
            v-if="logoSuccess"
            variant="success"
            dismissible
            :dismiss-label="t('shopSettings.dismissNotice')"
            @dismiss="logoSuccess = null"
          >
            {{ logoSuccess }}
          </BaseAlert>

          <BaseAlert v-if="logoError" variant="error">
            {{ logoError }}
          </BaseAlert>

          <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <ShopLogo
              :logo-url="displayedLogoUrl"
              :shop-name="shop.name"
              size="lg"
              :aria-label="t('shopSettings.logoPreviewAlt')"
            />

            <div class="space-y-3 min-w-0 flex-1">
              <input
                ref="fileInputRef"
                id="shop-logo-input"
                type="file"
                accept="image/png,image/jpeg,image/webp,.png,.jpg,.jpeg,.webp"
                class="sr-only"
                :disabled="isLogoBusy"
                @change="handleLogoFileChange"
              />

              <div class="flex flex-wrap items-center gap-2.5">
                <BaseButton
                  type="button"
                  variant="primary"
                  size="sm"
                  :disabled="isLogoBusy"
                  @click="triggerFilePicker"
                >
                  {{
                    isUploadingLogo
                      ? t('shopSettings.uploadingLogo')
                      : shop.logo_url
                        ? t('shopSettings.changeLogo')
                        : t('shopSettings.chooseLogo')
                  }}
                </BaseButton>

                <BaseButton
                  v-if="shop.logo_url"
                  type="button"
                  variant="danger"
                  size="sm"
                  :disabled="isLogoBusy"
                  @click="handleDeleteLogo"
                >
                  {{
                    isDeletingLogo
                      ? t('shopSettings.removingLogo')
                      : t('shopSettings.removeLogo')
                  }}
                </BaseButton>
              </div>

              <p class="text-xs text-ink-muted">
                {{ t('shopSettings.logoHint') }}
              </p>
            </div>
          </div>
        </BaseCard>

        <!-- Basic Shop Info Card -->
        <BaseCard padding="md">
          <form class="space-y-5" novalidate @submit.prevent="handleSaveInfo">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('shopSettings.infoSection') }}
            </h2>

            <BaseAlert
              v-if="infoSuccess"
              variant="success"
              dismissible
              :dismiss-label="t('shopSettings.dismissNotice')"
              @dismiss="infoSuccess = null"
            >
              {{ infoSuccess }}
            </BaseAlert>

            <BaseAlert v-if="infoError" variant="error">
              {{ infoError }}
            </BaseAlert>

            <div>
              <label for="shop-name" class="block text-xs font-medium text-ink-secondary mb-1.5">
                {{ t('shopSettings.nameLabel') }}
                <span class="text-red-600" aria-hidden="true">*</span>
              </label>
              <input
                id="shop-name"
                v-model="form.name"
                type="text"
                required
                maxlength="255"
                :disabled="isSavingInfo"
                :aria-invalid="Boolean(fieldErrors.name)"
                :aria-describedby="fieldErrors.name ? 'shop-name-error' : undefined"
                :placeholder="t('shopSettings.namePlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 transition-colors"
                :class="fieldErrors.name ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('name')"
              />
              <p v-if="fieldErrors.name" id="shop-name-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.name }}
              </p>
            </div>

            <div>
              <label for="shop-description" class="block text-xs font-medium text-ink-secondary mb-1.5">
                {{ t('shopSettings.descriptionLabel') }}
              </label>
              <textarea
                id="shop-description"
                v-model="form.description"
                rows="3"
                maxlength="255"
                :disabled="isSavingInfo"
                :aria-invalid="Boolean(fieldErrors.description)"
                :aria-describedby="fieldErrors.description ? 'shop-description-error' : undefined"
                :placeholder="t('shopSettings.descriptionPlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 transition-colors"
                :class="fieldErrors.description ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('description')"
              ></textarea>
              <p v-if="fieldErrors.description" id="shop-description-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.description }}
              </p>
            </div>

            <div class="flex justify-end pt-2 border-t border-line">
              <BaseButton type="submit" :disabled="isSavingInfo">
                {{ isSavingInfo ? t('shopSettings.savingInfo') : t('shopSettings.saveInfoButton') }}
              </BaseButton>
            </div>
          </form>
        </BaseCard>
      </template>
    </div>
  </DashboardLayout>
</template>

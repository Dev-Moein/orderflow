import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ShopLogo from '../src/components/ui/ShopLogo.vue'
import { i18n } from '../src/i18n'
import * as shopApi from '../src/services/shop'
import { useAuthStore } from '../src/stores/auth'
import { validateShopLogoFile } from '../src/utils/shopLogo'
import ShopSettingsView from '../src/views/ShopSettingsView.vue'

vi.mock('../src/services/shop', () => ({
  getShop: vi.fn(),
  updateShop: vi.fn(),
  uploadShopLogo: vi.fn(),
  deleteShopLogo: vi.fn(),
}))

const RouterLinkStub = {
  template: '<a><slot /></a>',
}

describe('Shop logo validation, fallback, and ShopSettingsView upload/delete', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.clearAllMocks()

    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = {
      id: 1,
      name: 'مدیر فروشگاه',
      email: 'owner@example.com',
      shop: {
        id: 1,
        name: 'گالری نگین',
        description: 'توضیح فروشگاه',
        logo_url: null,
        created_at: '2026-12-01T00:00:00Z',
      },
    }
  })

  it('validates allowed image types and 2MB max file size', () => {
    const validPng = new File([new Uint8Array([137, 80, 78, 71])], 'logo.png', { type: 'image/png' })
    const validJpg = new File([new Uint8Array([255, 216, 255])], 'logo.jpg', { type: 'image/jpeg' })
    const validWebp = new File([new Uint8Array([82, 73, 70, 70])], 'logo.webp', { type: 'image/webp' })
    const svgFile = new File(['<svg></svg>'], 'evil.svg', { type: 'image/svg+xml' })
    const pdfFile = new File(['%PDF'], 'doc.pdf', { type: 'application/pdf' })
    const hugePng = new File([new Uint8Array(2 * 1024 * 1024 + 1)], 'big.png', { type: 'image/png' })

    expect(validateShopLogoFile(validPng)).toBeNull()
    expect(validateShopLogoFile(validJpg)).toBeNull()
    expect(validateShopLogoFile(validWebp)).toBeNull()
    expect(validateShopLogoFile(svgFile)).toBe('invalidType')
    expect(validateShopLogoFile(pdfFile)).toBe('invalidType')
    expect(validateShopLogoFile(hugePng)).toBe('tooLarge')
  })

  it('renders logo image and falls back cleanly on missing or broken image', async () => {
    const emptyWrapper = mount(ShopLogo, {
      props: { logoUrl: null, shopName: 'گالری بهار' },
    })
    expect(emptyWrapper.find('img').exists()).toBe(false)
    expect(emptyWrapper.text()).toBe('گ')

    const imgWrapper = mount(ShopLogo, {
      props: {
        logoUrl: '/api/public/logos/11111111-1111-1111-1111-111111111111.png',
        shopName: 'گالری بهار',
      },
    })
    const img = imgWrapper.find('img')
    expect(img.exists()).toBe(true)
    await img.trigger('error')
    expect(imgWrapper.find('img').exists()).toBe(false)
    expect(imgWrapper.text()).toBe('گ')
  })

  it('uploads and deletes shop logo in ShopSettingsView and syncs authStore immediately', async () => {
    const initialShop = {
      id: 1,
      name: 'گالری نگین',
      description: 'توضیح فروشگاه',
      logo_url: null,
      created_at: '2026-12-01T00:00:00Z',
    }
    const uploadedUrl = '/api/public/logos/22222222-2222-2222-2222-222222222222.png'

    vi.mocked(shopApi.getShop).mockResolvedValue({ shop: initialShop })
    vi.mocked(shopApi.uploadShopLogo).mockResolvedValue({
      shop: { ...initialShop, logo_url: uploadedUrl },
    })
    vi.mocked(shopApi.deleteShopLogo).mockResolvedValue({
      shop: { ...initialShop, logo_url: null },
    })

    if (!URL.createObjectURL) {
      Object.defineProperty(URL, 'createObjectURL', { value: vi.fn(() => 'blob:preview'), configurable: true })
    }
    if (!URL.revokeObjectURL) {
      Object.defineProperty(URL, 'revokeObjectURL', { value: vi.fn(), configurable: true })
    }

    const wrapper = mount(ShopSettingsView, {
      global: {
        plugins: [i18n],
        stubs: { DashboardLayout: { template: '<div><slot /></div>' }, RouterLink: RouterLinkStub },
      },
    })
    await flushPromises()

    const authStore = useAuthStore()
    const input = wrapper.find('#shop-logo-input')

    // Reject SVG client-side without calling API
    const svgFile = new File(['<svg/>'], 'bad.svg', { type: 'image/svg+xml' })
    Object.defineProperty(input.element, 'files', { value: [svgFile], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(shopApi.uploadShopLogo).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('فقط فایل‌های تصویری با فرمت PNG، JPG یا WebP مجاز هستند.')

    // Upload valid PNG -> updates store immediately
    const pngFile = new File([new Uint8Array([137, 80, 78, 71])], 'brand.png', { type: 'image/png' })
    Object.defineProperty(input.element, 'files', { value: [pngFile], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(shopApi.uploadShopLogo).toHaveBeenCalledWith(pngFile)
    expect(authStore.user?.shop?.logo_url).toBe(uploadedUrl)
    expect(wrapper.text()).toContain('لوگوی فروشگاه با موفقیت آپلود و بروزرسانی شد.')

    // Delete logo -> updates store immediately
    const deleteBtn = wrapper.findAll('button').find((b) => b.text().includes('حذف لوگو'))
    expect(deleteBtn).toBeTruthy()
    await deleteBtn!.trigger('click')
    await flushPromises()
    expect(shopApi.deleteShopLogo).toHaveBeenCalledTimes(1)
    expect(authStore.user?.shop?.logo_url).toBeNull()
    expect(wrapper.text()).toContain('لوگوی فروشگاه با موفقیت حذف شد.')
  })
})

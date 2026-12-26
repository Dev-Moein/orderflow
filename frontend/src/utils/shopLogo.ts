export const MAX_SHOP_LOGO_BYTES = 2 * 1024 * 1024

const ALLOWED_LOGO_MIME_TYPES = new Set([
  'image/png',
  'image/jpeg',
  'image/webp',
])

const ALLOWED_LOGO_EXTENSIONS = new Set(['png', 'jpg', 'jpeg', 'webp'])

export type ShopLogoValidationError = 'invalidType' | 'tooLarge'

export function validateShopLogoFile(file: File): ShopLogoValidationError | null {
  const extension = file.name.split('.').pop()?.toLowerCase() ?? ''
  const mime = file.type.toLowerCase()

  const isAllowedExtension = ALLOWED_LOGO_EXTENSIONS.has(extension)
  const isAllowedMime = mime === '' ? isAllowedExtension : ALLOWED_LOGO_MIME_TYPES.has(mime)

  if (!isAllowedMime || (extension !== '' && !isAllowedExtension)) {
    return 'invalidType'
  }

  if (file.size > MAX_SHOP_LOGO_BYTES) {
    return 'tooLarge'
  }

  return null
}

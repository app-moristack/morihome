import { t } from '@/i18n'
import { categoryLabel } from '@/i18n/labels'
import { useLocale } from '@/hooks/useLocale'
import { ArrowDown, ArrowUp, ImagePlus, Images, Trash2 } from 'lucide-react'
import { useRef, useState } from 'react'
import { ApiError } from '@/api/client'
import { PageHeader } from '@/components/layout/PageHeader'
import { Button } from '@/components/ui/Button'
import { SelectField } from '@/components/ui/Field'
import { EmptyState } from '@/components/ui/EmptyState'
import { Skeleton } from '@/components/ui/Skeleton'
import {
  useDeletePortfolioImage,
  useOwnProfile,
  usePortfolio,
  useReorderPortfolio,
  useUploadPortfolioImage,
} from '@/hooks/useProviderQueries'
import { compressImage } from '@/lib/compressImage'
import { useToast } from '@/hooks/useToast'

const UPLOAD_MAX_DIMENSION = 1600

export default function ProviderPortfolioPage() {
  useLocale()
  const fileInput = useRef<HTMLInputElement>(null)
  const [isUploading, setIsUploading] = useState(false)
  const { data: portfolio = [], isLoading } = usePortfolio()
  const { data: profile } = useOwnProfile()
  const provider = profile?.data
  const services = provider?.service_categories ?? []
  const eligible = provider?.selected_service_ids ?? []
  const serviceIds = new Set(services.map((service) => service.id))
  const otherPhotos = portfolio.filter((image) => !serviceIds.has(image.service_category_id ?? 0))
  const [selection, setSelection] = useState<string>()
  const defaultService = eligible[0] ?? services[0]?.id
  const selected =
    selection ?? (defaultService ? String(defaultService) : otherPhotos.length ? 'unassigned' : '')
  const categoryId = Number(selected)
  const images =
    selected === 'unassigned'
      ? otherPhotos
      : portfolio.filter((image) => image.service_category_id === categoryId)
  const limit = eligible.includes(categoryId) ? (provider?.service_photo_limit ?? 0) : 0
  const canUpload = !isLoading && limit > images.length
  const uploadImage = useUploadPortfolioImage()
  const deleteImage = useDeletePortfolioImage()
  const reorder = useReorderPortfolio()
  const { showToast } = useToast()

  const handleFiles = async (files: FileList | null) => {
    if (!canUpload || !files || files.length === 0) {
      return
    }

    setIsUploading(true)

    for (const file of Array.from(files)) {
      try {
        const optimised = await compressImage(file, UPLOAD_MAX_DIMENSION)
        await uploadImage.mutateAsync({ file: optimised, serviceCategoryId: categoryId })
      } catch (error) {
        showToast(
          error instanceof ApiError
            ? (error.firstErrorFor('image') ?? error.firstErrorFor('service_category_id') ?? error.message)
            : t('Could not upload {name}.', { name: file.name }),
          'error',
        )
        break
      }
    }

    setIsUploading(false)

    if (fileInput.current) {
      fileInput.current.value = ''
    }
  }

  const move = (index: number, direction: -1 | 1) => {
    const current = images[index]
    const target = images[index + direction]
    if (!current || !target) return

    reorder.mutate(
      portfolio.map((image) => {
        if (image.id === current.id) return target.id
        if (image.id === target.id) return current.id
        return image.id
      }),
    )
  }

  return (
    <div className="container-page max-w-3xl py-8 sm:py-10">
      <PageHeader
        eyebrow={t('Provider dashboard')}
        title={t('Your portfolio')}
        description={t(
          'Photos of finished work are the single biggest reason customers choose one professional over another.',
        )}
        action={
          <Button
            isLoading={isUploading}
            disabled={!canUpload}
            onClick={() => fileInput.current?.click()}
            leadingIcon={<ImagePlus className="size-4" />}
          >
            {t('Add photos')}
          </Button>
        }
      />

      <input
        ref={fileInput}
        type="file"
        multiple
        disabled={!canUpload || isUploading}
        accept="image/jpeg,image/png,image/webp"
        className="sr-only"
        onChange={(event) => handleFiles(event.target.files)}
        aria-label={t('Upload portfolio photos')}
      />

      <SelectField
        label="Service for portfolio photos"
        value={selected}
        disabled={isUploading}
        onChange={(event) => setSelection(event.target.value)}
      >
        <option value="">{t('Select a service')}</option>
        {services.map((service) => (
          <option key={service.id} value={service.id}>
            {categoryLabel(service.name)}
          </option>
        ))}
        {otherPhotos.length > 0 && <option value="unassigned">{t('General portfolio')}</option>}
      </SelectField>
      {limit > 0 ? (
        <p className="mt-3 text-sm text-ink-500">
          {t('{count} of {limit} photos for this service', { count: images.length, limit })}
        </p>
      ) : (
        selected !== 'unassigned' && (
          <p className="mt-3 text-sm text-ink-500">
            {t('Choose a service covered by your current Services package.')}
          </p>
        )
      )}

      <div className="mt-6">
        {isLoading ? (
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            {Array.from({ length: 6 }, (_, index) => (
              <Skeleton key={index} className="aspect-4/3 rounded-card" />
            ))}
          </div>
        ) : images.length === 0 ? (
          <EmptyState
            icon={<Images className="size-6" aria-hidden />}
            title={t('No photos yet')}
            description={t('Add photos of completed work for this service.')}
            action={
              <Button
                disabled={!canUpload || isUploading}
                onClick={() => fileInput.current?.click()}
                leadingIcon={<ImagePlus className="size-4" />}
              >
                {t('Add your first photo')}
              </Button>
            }
          />
        ) : (
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            {images.map((image, index) => (
              <li key={image.id} className="card overflow-hidden">
                <img
                  src={image.url}
                  alt={image.caption ?? ''}
                  loading="lazy"
                  className="aspect-4/3 w-full bg-ink-50 object-cover"
                />
                <div className="flex items-center justify-between gap-1 p-2">
                  <div className="flex gap-0.5">
                    <button
                      type="button"
                      onClick={() => move(index, -1)}
                      disabled={index === 0}
                      className="grid size-9 place-items-center rounded-lg text-ink-500 hover:bg-ink-100 disabled:opacity-30"
                      aria-label={t('Move photo {number} earlier', { number: index + 1 })}
                    >
                      <ArrowUp className="size-4" aria-hidden />
                    </button>
                    <button
                      type="button"
                      onClick={() => move(index, 1)}
                      disabled={index === images.length - 1}
                      className="grid size-9 place-items-center rounded-lg text-ink-500 hover:bg-ink-100 disabled:opacity-30"
                      aria-label={t('Move photo {number} later', { number: index + 1 })}
                    >
                      <ArrowDown className="size-4" aria-hidden />
                    </button>
                  </div>

                  <button
                    type="button"
                    onClick={() =>
                      deleteImage.mutate(image.id, {
                        onSuccess: () => showToast('Photo removed.', 'success'),
                      })
                    }
                    className="grid size-9 place-items-center rounded-lg text-danger hover:bg-red-50"
                    aria-label={t('Remove photo {number}', { number: index + 1 })}
                  >
                    <Trash2 className="size-4" aria-hidden />
                  </button>
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}

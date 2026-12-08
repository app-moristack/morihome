import { X } from 'lucide-react'
import { useId, useState } from 'react'
import { TextField } from '@/components/ui/Field'
import { useLocale } from '@/hooks/useLocale'
import { useCategories } from '@/hooks/useSearchQueries'
import { t } from '@/i18n'
import { categoryLabel } from '@/i18n/labels'
import type { ServiceCategoryTag } from '@/types/api'

type ServiceCategoryPickerProps = {
  selectedIds: number[]
  savedCategories?: ServiceCategoryTag[]
  onChange: (ids: number[]) => void
  max?: number
}

function searchText(value: string): string {
  return value.trim().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '')
}

export function ServiceCategoryPicker({
  selectedIds,
  savedCategories = [],
  onChange,
  max = 10,
}: ServiceCategoryPickerProps) {
  useLocale()
  const { data: categories = [], isLoading, isError } = useCategories()
  const [query, setQuery] = useState('')
  const [isOpen, setIsOpen] = useState(false)
  const inputId = useId()
  const resultsId = inputId + '-results'
  const atLimit = selectedIds.length >= max
  const term = searchText(query)
  const categoriesById = new Map(
    [...savedCategories, ...categories].map((category) => [category.id, category]),
  )
  const matches =
    isOpen && !atLimit
      ? categories.filter(
          ({ id, name }) =>
            !selectedIds.includes(id) &&
            (searchText(categoryLabel(name)).includes(term) || searchText(name).includes(term)),
        )
      : []

  function add(id: number) {
    if (atLimit || selectedIds.includes(id)) return
    onChange([...selectedIds, id])
    setQuery('')
    document.getElementById(inputId)?.focus()
  }

  return (
    <div
      className="grid gap-2"
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget)) setIsOpen(false)
      }}
    >
      <TextField
        id={inputId}
        label="Search services"
        type="search"
        placeholder={t('e.g. Plumber')}
        value={query}
        disabled={atLimit}
        aria-controls={matches.length > 0 ? resultsId : undefined}
        onFocus={() => setIsOpen(true)}
        onChange={(event) => {
          setQuery(event.target.value)
          setIsOpen(true)
        }}
        onKeyDown={(event) => {
          if (event.key === 'Escape') setIsOpen(false)
          if (event.key !== 'Enter') return
          event.preventDefault()
          if (isOpen && matches[0]) add(matches[0].id)
        }}
      />
      {isOpen &&
        !atLimit &&
        (matches.length > 0 ? (
          <ul
            id={resultsId}
            aria-label={t('Matching services')}
            className="max-h-48 overflow-y-auto rounded-xl border border-ink-200 p-1"
          >
            {matches.map(({ id, name }) => (
              <li key={id}>
                <button
                  type="button"
                  className="min-h-11 w-full rounded-lg px-3 text-left text-sm font-semibold hover:bg-ink-50"
                  onClick={() => add(id)}
                >
                  {categoryLabel(name)}
                </button>
              </li>
            ))}
          </ul>
        ) : (
          <p role="status" className="text-sm text-ink-500">
            {isLoading
              ? t('Searching…')
              : isError
                ? t('Could not load services.')
                : t('No matching services.')}
          </p>
        ))}
      {selectedIds.length > 0 && (
        <ul aria-label={t('Selected services')} className="flex flex-wrap gap-2">
          {selectedIds.map((id) => {
            const category = categoriesById.get(id)
            if (!category) return null
            const name = categoryLabel(category.name)
            return (
              <li key={id}>
                <button
                  type="button"
                  className="inline-flex min-h-9 items-center gap-2 rounded-full bg-brand-100 px-3 text-sm font-semibold hover:bg-brand-200"
                  aria-label={t('Remove {service}', { service: name })}
                  onClick={() => onChange(selectedIds.filter((entry) => entry !== id))}
                >
                  {name}
                  <X className="size-4" aria-hidden />
                </button>
              </li>
            )
          })}
        </ul>
      )}
      <p className="text-sm text-ink-500">
        {selectedIds.length} {t('of')} {max} {t('selected. The first stays your main trade.')}
      </p>
    </div>
  )
}

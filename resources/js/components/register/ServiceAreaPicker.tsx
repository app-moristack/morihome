import { X } from 'lucide-react'
import { useId, useState } from 'react'
import { TextField } from '@/components/ui/Field'
import { useLocalities } from '@/hooks/useSearchQueries'
import { t } from '@/i18n'
import { MAX_SERVICE_AREAS } from '@/lib/schemas'

function searchText(value: string): string {
  return value.trim().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '')
}

export function ServiceAreaPicker({
  value,
  onChange,
  error,
}: {
  value: string[]
  onChange: (areas: string[]) => void
  error?: string
}) {
  const { data: localities = [], isLoading, isError } = useLocalities()
  const [query, setQuery] = useState('')
  const inputId = useId()
  const term = searchText(query)
  const selected = new Set(value.map(searchText))
  const atLimit = value.length >= MAX_SERVICE_AREAS
  const matches =
    term && !atLimit
      ? localities.filter(({ name }) => searchText(name).includes(term) && !selected.has(searchText(name)))
      : []

  const customArea =
    term && !atLimit && !isLoading && matches.length === 0 && !selected.has(term) ? query.trim() : ''

  function add(name: string) {
    onChange([...value, name])
    setQuery('')
    document.getElementById(inputId)?.focus()
  }

  return (
    <div className="grid gap-2">
      <TextField
        id={inputId}
        maxLength={120}
        label="Other areas you serve"
        type="search"
        value={query}
        placeholder={t('Search for a town or village')}
        {...(error ? { error } : {})}
        disabled={atLimit}
        onChange={(event) => setQuery(event.target.value)}
        onKeyDown={(event) => {
          if (event.key !== 'Enter') return
          event.preventDefault()
          const area = matches[0]?.name || customArea
          if (area) add(area)
        }}
      />
      {term &&
        !atLimit &&
        (matches.length > 0 ? (
          <ul
            aria-label={t('Matching service areas')}
            className="max-h-48 overflow-y-auto rounded-xl border border-ink-200 p-1"
          >
            {matches.map(({ id, name, district }) => (
              <li key={id}>
                <button
                  type="button"
                  className="flex min-h-11 w-full items-center justify-between gap-3 rounded-lg px-3 text-left text-sm hover:bg-ink-50"
                  onClick={() => add(name)}
                >
                  <span className="font-semibold">{name}</span>
                  <span className="text-xs text-ink-500">{district}</span>
                </button>
              </li>
            ))}
          </ul>
        ) : customArea ? (
          <button
            type="button"
            className="w-fit rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-ink-50"
            onClick={() => add(customArea)}
          >
            {t('Add “{area}”', { area: customArea })}
          </button>
        ) : (
          <p role="status" className="text-sm text-ink-500">
            {isLoading
              ? t('Searching…')
              : isError
                ? t('Could not load service areas.')
                : t('No matching service areas.')}
          </p>
        ))}
      {value.length > 0 && (
        <ul aria-label={t('Selected service areas')} className="flex flex-wrap gap-2">
          {value.map((area) => (
            <li key={area}>
              <button
                type="button"
                className="inline-flex min-h-9 items-center gap-2 rounded-full bg-ink-100 px-3 text-sm font-semibold hover:bg-ink-200"
                aria-label={t('Remove {area}', { area })}
                onClick={() => onChange(value.filter((item) => item !== area))}
              >
                {area}
                <X className="size-4" aria-hidden />
              </button>
            </li>
          ))}
        </ul>
      )}
      {atLimit && (
        <p className="text-sm text-ink-500">
          {t('You can select up to {count} areas.', { count: MAX_SERVICE_AREAS })}
        </p>
      )}
    </div>
  )
}

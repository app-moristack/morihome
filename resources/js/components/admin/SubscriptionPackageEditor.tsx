import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError } from '@/api/client'
import { adminApi } from '@/api/endpoints'
import { Button } from '@/components/ui/Button'
import { SelectField, TextAreaField, TextField } from '@/components/ui/Field'
import { Skeleton } from '@/components/ui/Skeleton'
import { useToast } from '@/hooks/useToast'
import { t } from '@/i18n'
import { planLabel } from '@/i18n/labels'
import type { Subscription } from '@/types/api'

const PACKAGE_QUERY = ['admin', 'subscription-packages'] as const
const BENEFITS = {
  business_verification_eligible: 'Business verification eligible',
  priority_in_search: 'Priority in search',
  featured_items: 'Featured placement',
  homepage_exposure: 'Homepage exposure',
} as const
const BENEFIT_FIELDS = Object.keys(BENEFITS) as (keyof typeof BENEFITS)[]

function PackageForm({ plan }: { plan: Subscription }) {
  const queryClient = useQueryClient()
  const { showToast } = useToast()
  const fields = [
    { name: 'price_rupees', label: 'Price (Rs)', max: 4294967295, editable: plan.tier !== 'free' },
    {
      name: 'duration_months',
      label: 'Subscription duration (months)',
      max: 255,
      editable: plan.tier !== 'free',
    },
    { name: 'active_item_limit', label: 'Active item limit', max: 65535, editable: true },
    { name: 'photos_per_item_limit', label: 'Photos per item', max: 65535, editable: true },
    {
      name: 'item_duration_months',
      label: 'Listing duration (months)',
      max: 255,
      editable: plan.category !== 'services',
    },
  ] as const
  const save = useMutation({
    mutationFn: (changes: Record<string, string | number | boolean>) =>
      adminApi.updateSubscriptionPackage(plan.id, changes),
    onSuccess: (updated) => {
      queryClient.setQueryData<Subscription[]>(PACKAGE_QUERY, (plans) =>
        plans?.map((item) => (item.id === updated.id ? updated : item)),
      )
      void queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
      void queryClient.invalidateQueries({ queryKey: ['admin', 'subscriptions'] })
      void queryClient.invalidateQueries({ queryKey: ['provider'] })
      showToast(t('Package updated.'), 'success')
    },
  })
  const error = save.error instanceof ApiError ? save.error : null

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const changes: Record<string, string | number | boolean> = {}
    for (const name of ['name', 'description'] as const) {
      const value = String(form.get(name)).trim()
      if (value !== plan[name]) changes[name] = value
    }
    for (const { name, editable } of fields) {
      if (!editable) continue
      const value = Number(form.get(name))
      if (value !== plan[name]) changes[name] = value
    }
    for (const name of BENEFIT_FIELDS) {
      const value = form.has(name)
      if (value !== plan[name]) changes[name] = value
    }
    if (Object.keys(changes).length) save.mutate(changes)
  }

  return (
    <form onSubmit={submit}>
      <fieldset disabled={save.isPending} className="grid gap-4">
        <TextField
          name="name"
          label="Package name"
          defaultValue={plan.name}
          maxLength={255}
          error={error?.firstErrorFor('name')}
          required
        />
        <TextAreaField
          name="description"
          label="Description"
          defaultValue={plan.description}
          maxLength={2000}
          error={error?.firstErrorFor('description')}
          required
        />
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {fields.map(({ name, label, max, editable }) =>
            editable || name === 'price_rupees' ? (
              <TextField
                key={name}
                name={name}
                label={label}
                type="number"
                min={editable ? 1 : 0}
                max={max}
                defaultValue={plan[name] ?? undefined}
                readOnly={!editable}
                error={error?.firstErrorFor(name)}
                required={editable}
              />
            ) : null,
          )}
        </div>
        <div className="flex flex-wrap gap-x-5 gap-y-2">
          {BENEFIT_FIELDS.map((name) => (
            <label key={name} className="flex items-center gap-2 text-sm">
              <input type="checkbox" name={name} defaultChecked={plan[name]} />
              {t(BENEFITS[name])}
            </label>
          ))}
        </div>
        {save.isError && (
          <p role="alert" className="text-sm text-danger">
            {error?.message ?? t('Could not update the package.')}
          </p>
        )}
        <Button type="submit" isLoading={save.isPending} className="justify-self-start">
          {t('Save package')}
        </Button>
      </fieldset>
    </form>
  )
}

export function SubscriptionPackageEditor() {
  const [selectedId, setSelectedId] = useState('')
  const {
    data: plans = [],
    isLoading,
    isError,
    refetch,
  } = useQuery({
    queryKey: PACKAGE_QUERY,
    queryFn: adminApi.subscriptionPackages,
  })
  const plan = plans.find((item) => String(item.id) === selectedId)

  return (
    <section className="grid gap-4 rounded-xl border border-ink-100 bg-white p-5">
      <h2 className="text-lg font-bold">{t('Subscription packages')}</h2>
      {isLoading ? (
        <Skeleton className="h-12 rounded-xl" />
      ) : isError ? (
        <div className="flex flex-wrap items-center gap-3">
          <p role="alert" className="text-danger">
            {t('Could not load subscription packages.')}
          </p>
          <Button type="button" variant="ghost" onClick={() => void refetch()}>
            {t('Try again')}
          </Button>
        </div>
      ) : (
        <>
          <SelectField
            label="Package to edit"
            value={selectedId}
            onChange={(event) => setSelectedId(event.target.value)}
          >
            <option value="">{t('Select a package')}</option>
            {plans.map((item) => (
              <option key={item.id} value={item.id}>
                {planLabel(item.name)}
              </option>
            ))}
          </SelectField>
          {plan && <PackageForm key={plan.id} plan={plan} />}
        </>
      )}
    </section>
  )
}

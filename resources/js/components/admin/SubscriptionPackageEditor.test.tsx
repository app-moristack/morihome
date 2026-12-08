import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { adminApi } from '@/api/endpoints'
import { renderWithProviders } from '@/test/renderWithProviders'
import type { Subscription } from '@/types/api'
import { SubscriptionPackageEditor } from './SubscriptionPackageEditor'

it('updates the selected paid package price without sending untouched fields', async () => {
  const plan: Subscription = {
    id: 2,
    category: 'services',
    category_label: 'Services',
    tier: 'plus',
    tier_label: 'Plus',
    slug: 'services-plus',
    name: 'Services Plus',
    description: 'More services and photos.',
    price_rupees: 499,
    duration_months: 6,
    active_item_limit: 5,
    photos_per_item_limit: 5,
    item_duration_months: null,
    business_verification_eligible: true,
    priority_in_search: false,
    featured_items: false,
    homepage_exposure: false,
  }
  vi.spyOn(adminApi, 'subscriptionPackages').mockResolvedValue([plan])
  const save = vi
    .spyOn(adminApi, 'updateSubscriptionPackage')
    .mockResolvedValue({ ...plan, price_rupees: 599 })
  const user = userEvent.setup()
  renderWithProviders(<SubscriptionPackageEditor />)

  await user.selectOptions(
    await screen.findByLabelText('Package to edit', { selector: 'select' }),
    'Services Plus',
  )
  const price = screen.getByRole('spinbutton', { name: 'Price (Rs)' })
  await user.clear(price)
  await user.type(price, '599')
  await user.click(screen.getByRole('button', { name: 'Save package' }))

  await waitFor(() => expect(save).toHaveBeenCalledWith(2, { price_rupees: 599 }))
  expect(await screen.findByText('Package updated.')).toBeVisible()
})

import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { providerApi, publicApi } from '@/api/endpoints'
import { renderWithProviders } from '@/test/renderWithProviders'
import type { Subscription } from '@/types/api'
import { SubscriptionManager } from './SubscriptionManager'

const paid: Subscription = {
  id: 1,
  category: 'sales',
  category_label: 'Property Sale',
  tier: 'plus',
  tier_label: 'Plus',
  slug: 'sales-plus',
  name: 'Sales Plus',
  description: '',
  price_rupees: 699,
  duration_months: 6,
  active_item_limit: 3,
  photos_per_item_limit: 10,
  item_duration_months: 6,
  business_verification_eligible: true,
  priority_in_search: false,
  featured_items: true,
  homepage_exposure: false,
}

it('explains payment before requesting a plan and shows the selected paid amount', async () => {
  vi.spyOn(providerApi, 'subscriptions').mockResolvedValue([])
  vi.spyOn(publicApi, 'subscriptions').mockResolvedValue([
    { ...paid, id: 2, tier: 'free', tier_label: 'Free', price_rupees: 0 },
    paid,
  ])
  const user = userEvent.setup()
  renderWithProviders(<SubscriptionManager providerType="individual" />)

  const preview = within(await screen.findByRole('region', { name: 'How to pay' }))
  expect(preview.getByText(/submit your subscription request first/i)).toBeVisible()
  expect(preview.getByText('Juice')).toBeVisible()
  expect(preview.getByText(/proof of payment on WhatsApp/i)).toBeVisible()
  expect(preview.queryByText('Rs 699')).not.toBeInTheDocument()

  await user.click(screen.getByRole('button', { name: /Plus/ }))
  expect(preview.getByText('Rs 699')).toBeVisible()

  await user.click(screen.getByRole('button', { name: /Free/ }))
  expect(screen.getByText('No payment required')).toBeVisible()
  expect(screen.queryByRole('region', { name: 'How to pay' })).not.toBeInTheDocument()
})

it('shows the saved price for a pending request after the catalog price changes', async () => {
  vi.spyOn(providerApi, 'subscriptions').mockResolvedValue([
    {
      ...paid,
      membership: {
        id: 10,
        starts_at: null,
        ends_at: null,
        state: 'awaiting_approval',
        approved_at: null,
        requested_price_rupees: 499,
      },
    },
  ])
  vi.spyOn(publicApi, 'subscriptions').mockResolvedValue([paid])
  renderWithProviders(<SubscriptionManager providerType="individual" />)

  const payment = within(await screen.findByRole('region', { name: 'Payment procedure' }))
  expect(payment.getByText('Rs 499')).toBeVisible()
  expect(payment.queryByText('Rs 699')).not.toBeInTheDocument()
})

import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import { SubscriptionPlans } from './SubscriptionPlans'

vi.mock('@/hooks/useSearchQueries', () => ({
  useSubscriptions: () => ({
    data: [
      { id: 1, category: 'services', name: 'Services Plus' },
      { id: 2, category: 'rental', name: 'Rental Plus' },
      { id: 3, category: 'sales', name: 'Sales Plus' },
    ].map((plan) => ({
      ...plan,
      tier: 'plus',
      description: 'Example subscription',
      price_rupees: 499,
      duration_months: 6,
      active_item_limit: 5,
      photos_per_item_limit: 5,
    })),
  }),
}))

it('shows only the selected subscription category and links to registration without a plan', async () => {
  const user = userEvent.setup()
  renderWithProviders(<SubscriptionPlans />)
  const services = screen.getByRole('tab', { name: 'Services' })
  const sales = screen.getByRole('tab', { name: 'Sales' })

  expect(services).toHaveAttribute('aria-selected', 'true')
  expect(within(screen.getByRole('tabpanel')).getAllByRole('heading')).toHaveLength(1)
  expect(screen.getByRole('heading', { name: 'Services Plus' })).toBeVisible()

  services.focus()
  await user.keyboard('{ArrowRight}')
  expect(screen.getByRole('tab', { name: 'Rental' })).toHaveFocus()
  expect(screen.getByRole('heading', { name: 'Rental Plus' })).toBeVisible()
  expect(screen.queryByRole('heading', { name: 'Services Plus' })).not.toBeInTheDocument()

  await user.click(sales)
  expect(screen.getByRole('heading', { name: 'Sales Plus' })).toBeVisible()
  expect(screen.queryByRole('heading', { name: 'Rental Plus' })).not.toBeInTheDocument()
  expect(screen.getAllByRole('link')).toEqual([screen.getByRole('link', { name: 'Join now' })])
  expect(screen.getByRole('link', { name: 'Join now' })).toHaveAttribute('href', '/register')
})

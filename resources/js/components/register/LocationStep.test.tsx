import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import { LocationStep } from './LocationStep'

vi.mock('@/hooks/useSearchQueries', () => ({
  useLocalities: () => ({
    data: [
      { id: 1, name: 'Vacoas', district: 'Plaines Wilhems' },
      { id: 2, name: 'Quatre Bornes', district: 'Plaines Wilhems' },
      { id: 3, name: 'Ébène', district: 'Plaines Wilhems' },
    ],
  }),
}))

vi.mock('@/components/search/AddressAutocomplete', () => ({ AddressAutocomplete: () => null }))

it('searches and submits several service areas while allowing saved selections to be removed', async () => {
  const user = userEvent.setup()
  const onSubmit = vi.fn()
  renderWithProviders(
    <LocationStep
      defaultValues={{
        address: '10 Royal Road',
        locality: 'Port Louis',
        latitude: -20.16,
        longitude: 57.5,
        service_areas: ['Vacoas'],
      }}
      onSubmit={onSubmit}
      onBack={vi.fn()}
    />,
  )
  const search = screen.getByRole('searchbox', { name: 'Other areas you serve' })

  await user.type(search, 'quatre')
  await user.click(screen.getByRole('button', { name: /Quatre Bornes/ }))
  await user.type(search, 'ebene{Enter}')
  expect(onSubmit).not.toHaveBeenCalled()
  expect(screen.getByRole('button', { name: 'Remove Ébène' })).toBeVisible()
  await user.click(screen.getByRole('button', { name: 'Remove Vacoas' }))
  await user.type(search, 'Petit Verger')
  await user.click(screen.getByRole('button', { name: 'Add “Petit Verger”' }))
  await user.click(screen.getByRole('button', { name: 'Continue' }))

  expect(onSubmit).toHaveBeenCalledWith(
    expect.objectContaining({ service_areas: ['Quatre Bornes', 'Ébène', 'Petit Verger'] }),
  )
})

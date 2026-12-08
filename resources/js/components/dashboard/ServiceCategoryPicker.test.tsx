import { useState } from 'react'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import { ServiceCategoryPicker } from './ServiceCategoryPicker'

vi.mock('@/hooks/useSearchQueries', () => ({
  useCategories: () => ({
    data: [
      { id: 1, name: 'Plumber' },
      { id: 2, name: 'Electrician' },
    ],
  }),
}))

function Example({ max = 2 }: { max?: number }) {
  const [ids, setIds] = useState<number[]>([])
  return <ServiceCategoryPicker selectedIds={ids} onChange={setIds} max={max} />
}

it('finds services by text, selects several, and allows removing a selection at the plan limit', async () => {
  const user = userEvent.setup()
  renderWithProviders(<Example />)
  const search = screen.getByRole('searchbox', { name: 'Search services' })

  await user.type(search, 'plumb')
  expect(screen.queryByRole('button', { name: 'Electrician' })).not.toBeInTheDocument()
  await user.click(screen.getByRole('button', { name: 'Plumber' }))
  expect(screen.getByRole('button', { name: 'Remove Plumber' })).toBeVisible()

  await user.type(search, 'elect{Enter}')
  expect(screen.getByRole('button', { name: 'Remove Electrician' })).toBeVisible()
  expect(search).toBeDisabled()

  await user.click(screen.getByRole('button', { name: 'Remove Plumber' }))
  expect(search).toBeEnabled()
  expect(screen.queryByRole('button', { name: 'Remove Plumber' })).not.toBeInTheDocument()
})

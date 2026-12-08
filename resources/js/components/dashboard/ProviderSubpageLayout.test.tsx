import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router'
import { expect, it } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import { ProviderSubpageLayout } from './ProviderSubpageLayout'

it('lets a provider who opened a subpage directly return to their dashboard', async () => {
  renderWithProviders(
    <Routes>
      <Route path="/dashboard">
        <Route index element={<h1>Dashboard overview</h1>} />
        <Route element={<ProviderSubpageLayout />}>
          <Route path="portfolio" element={<h1>Portfolio</h1>} />
        </Route>
      </Route>
    </Routes>,
    { route: '/dashboard/portfolio' },
  )

  await userEvent.click(screen.getByRole('link', { name: 'Back to dashboard' }))

  expect(screen.getByRole('heading', { name: 'Dashboard overview' })).toBeVisible()
  expect(screen.queryByRole('link', { name: 'Back to dashboard' })).not.toBeInTheDocument()
})

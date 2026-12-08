import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router'
import { expect, it, vi } from 'vitest'
import { ApiError } from '@/api/client'
import { providerApi } from '@/api/endpoints'
import { renderWithProviders } from '@/test/renderWithProviders'
import type { OwnedProvider } from '@/types/api'
import { ProfileForm } from './ProfileForm'

vi.mock('@/components/search/AddressAutocomplete', () => ({ AddressAutocomplete: () => null }))
vi.mock('@/hooks/useSearchQueries', () => ({ useCategories: () => ({ data: [] }) }))

const provider: OwnedProvider = {
  id: 1,
  slug: 'test-provider',
  name: 'Test Provider',
  provider_type: 'individual',
  description: null,
  phone: '+23057654321',
  whatsapp_phone: null,
  email: null,
  website: null,
  social_links: null,
  address: '10 Royal Road',
  locality: 'Port Louis',
  latitude: -20.16,
  longitude: 57.5,
  service_areas: null,
  logo_url: null,
  cover_url: null,
  approval_status: 'draft',
  approval_status_label: 'Draft',
  can_submit_for_review: true,
  is_publicly_visible: false,
  is_verified: false,
  is_featured: false,
  rejection_reason: null,
  submitted_at: null,
  approved_at: null,
  service_selection_limit: 1,
  service_categories: [],
  portfolio_images: [],
  opening_hours: [],
}

function renderEditPage() {
  renderWithProviders(
    <Routes>
      <Route path="/dashboard/profile" element={<ProfileForm provider={provider} />} />
      <Route path="/dashboard" element={<h1>Dashboard overview</h1>} />
    </Routes>,
    { route: '/dashboard/profile' },
  )
}

it('returns to the dashboard after the profile saves', async () => {
  vi.spyOn(providerApi, 'updateProfile').mockResolvedValue(provider)
  renderEditPage()

  await userEvent.click(screen.getByRole('button', { name: 'Save changes' }))

  expect(await screen.findByRole('heading', { name: 'Dashboard overview' })).toBeVisible()
})

it('stays on the edit page when saving fails', async () => {
  vi.spyOn(providerApi, 'updateProfile').mockRejectedValue(new ApiError(422, 'Could not save these details.'))
  renderEditPage()

  await userEvent.click(screen.getByRole('button', { name: 'Save changes' }))

  expect(await screen.findByText('Could not save these details.')).toBeVisible()
  expect(screen.getByRole('button', { name: 'Save changes' })).toBeVisible()
})

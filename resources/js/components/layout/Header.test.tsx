import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import { Header } from './Header'

const { useAuth } = vi.hoisted(() => ({ useAuth: vi.fn() }))
vi.mock('@/hooks/useAuth', () => ({ useAuth }))

it('shows professional destinations in the workspace menu without admin or signup links', async () => {
  useAuth.mockReturnValue({ isAuthenticated: true, isProvider: true, isAdmin: false })
  renderWithProviders(<Header />, { route: '/dashboard/portfolio' })

  const main = within(screen.getByRole('navigation', { name: 'Main' }))
  expect(main.getByRole('link', { name: 'Your portfolio' })).toHaveAttribute('aria-current', 'page')
  await userEvent.click(screen.getByRole('button', { name: 'Open menu' }))

  const mobile = within(screen.getByRole('navigation', { name: 'Mobile' }))
  expect(mobile.getByRole('link', { name: 'My dashboard' })).toHaveAttribute('href', '/dashboard')
  expect(mobile.getByRole('link', { name: 'Edit your profile' })).toHaveAttribute(
    'href',
    '/dashboard/profile',
  )
  expect(mobile.getByRole('link', { name: 'Security' })).toHaveAttribute('href', '/dashboard/security')
  expect(mobile.queryByRole('link', { name: 'Admin' })).not.toBeInTheDocument()
  expect(mobile.queryByRole('link', { name: 'Join us' })).not.toBeInTheDocument()
  await userEvent.click(mobile.getByRole('link', { name: 'Your portfolio' }))
  expect(screen.queryByRole('navigation', { name: 'Mobile' })).not.toBeInTheDocument()
})

it('gives administrators access to administration and shows signup links to guests only', async () => {
  useAuth.mockReturnValue({ isAuthenticated: true, isProvider: false, isAdmin: true })
  const { rerender } = renderWithProviders(<Header />)
  await userEvent.click(screen.getByRole('button', { name: 'Open menu' }))

  const mobile = within(screen.getByRole('navigation', { name: 'Mobile' }))
  expect(mobile.getByRole('link', { name: 'Admin' })).toHaveAttribute('href', '/admin')
  expect(mobile.queryByRole('link', { name: 'My dashboard' })).not.toBeInTheDocument()
  expect(mobile.queryByRole('link', { name: 'Join us' })).not.toBeInTheDocument()

  useAuth.mockReturnValue({ isAuthenticated: false, isProvider: false, isAdmin: false })
  rerender(<Header />)
  expect(mobile.getByRole('link', { name: 'Join us' })).toBeVisible()
  expect(mobile.queryByRole('link', { name: 'Admin' })).not.toBeInTheDocument()
})

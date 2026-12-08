import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { Route, Routes } from 'react-router'
import type { AuthenticatedUser } from '@/types/api'
import { authApi } from '@/api/endpoints'
import LoginPage from './LoginPage'
import { AuthProvider } from '@/providers/AuthProvider'
import { renderWithProviders } from '@/test/renderWithProviders'

beforeEach(() => {
  vi.spyOn(authApi, 'currentUser').mockRejectedValue(new Error('Unauthenticated'))
})

describe('Login page', () => {
  it('links to registration and toggles password visibility without an account-type selector', async () => {
    renderWithProviders(
      <AuthProvider>
        <LoginPage />
      </AuthProvider>,
      { route: '/login' },
    )
    expect(screen.getByRole('link', { name: 'Create Account' })).toHaveAttribute('href', '/register')
    expect(screen.queryByRole('radio')).not.toBeInTheDocument()
    const password = screen.getByLabelText(/^Password/)
    await userEvent.type(password, 'sample-password')
    await userEvent.click(screen.getByRole('button', { name: 'Show password' }))
    expect(password).toHaveAttribute('type', 'text')
    expect(password).toHaveValue('sample-password')
    await userEvent.click(screen.getByRole('button', { name: 'Hide password' }))
    expect(password).toHaveAttribute('type', 'password')
  })

  it('routes an administrator to the admin dashboard from a provider sign-in link', async () => {
    const admin: AuthenticatedUser = {
      id: 1,
      name: 'Test Admin',
      phone: '+23057654321',
      email: 'admin@example.mu',
      roles: ['admin'],
      provider: null,
    }
    vi.spyOn(authApi, 'login').mockResolvedValue(admin)
    renderWithProviders(
      <AuthProvider>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/admin" element={<h1>Administration dashboard</h1>} />
          <Route path="/dashboard" element={<h1>Provider dashboard</h1>} />
        </Routes>
      </AuthProvider>,
      { route: '/login?next=%2Fdashboard' },
    )

    await userEvent.type(screen.getByLabelText(/Mobile number or email/), 'admin@example.mu')
    await userEvent.type(screen.getByLabelText(/^Password/), 'sample-password')
    await userEvent.click(screen.getByRole('button', { name: 'Sign In' }))

    expect(await screen.findByRole('heading', { name: 'Administration dashboard' })).toBeVisible()
  })

  it('submits credentials through the existing login flow and displays errors', async () => {
    const login = vi.spyOn(authApi, 'login').mockRejectedValue(new Error('Login failed'))
    renderWithProviders(
      <AuthProvider>
        <LoginPage />
      </AuthProvider>,
      { route: '/login' },
    )
    await userEvent.type(screen.getByLabelText(/Mobile number or email/), 'test@example.com')
    await userEvent.type(screen.getByLabelText(/^Password/), 'sample-password')
    await userEvent.click(screen.getByRole('checkbox', { name: 'Keep me signed in' }))
    await userEvent.click(screen.getByRole('button', { name: 'Sign In' }))
    expect(login).toHaveBeenCalledWith(
      { identifier: 'test@example.com', password: 'sample-password', remember: true },
      expect.anything(),
    )
    expect(await screen.findByRole('alert')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Sign In' })).toBeEnabled()
  })
})

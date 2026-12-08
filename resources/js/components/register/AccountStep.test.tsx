import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import * as client from '@/api/client'
import { AccountStep } from './AccountStep'

it('shows server WhatsApp validation on the details step and advances only after correction', async () => {
  const request = vi
    .spyOn(client, 'apiRequest')
    .mockRejectedValueOnce(
      new client.ApiError(422, 'Invalid number', { whatsapp_phone: ['Enter a valid WhatsApp number.'] }),
    )
    .mockResolvedValueOnce(undefined)
  const next = vi.fn()
  renderWithProviders(
    <AccountStep
      defaultValues={{
        provider_type: 'individual',
        name: 'Test Professional',
        phone: '57654321',
        whatsapp_phone: '57654323',
        email: 'professional@example.mu',
      }}
      onSubmit={next}
    />,
  )
  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  expect(await screen.findByText('Enter a valid WhatsApp number.')).toBeInTheDocument()
  expect(screen.getByLabelText('WhatsApp number')).toHaveFocus()
  expect(next).not.toHaveBeenCalled()
  await userEvent.clear(screen.getByLabelText('WhatsApp number'))
  await userEvent.type(screen.getByLabelText('WhatsApp number'), '57654322')
  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  expect(request).toHaveBeenLastCalledWith('/register/validate-account', {
    method: 'POST',
    body: expect.objectContaining({ whatsapp_phone: '57654322' }),
  })
  expect(next).toHaveBeenCalledOnce()
})

it('stays on the details step if validation is unavailable', async () => {
  vi.spyOn(client, 'apiRequest').mockRejectedValue(new Error('Offline'))
  const next = vi.fn()
  renderWithProviders(
    <AccountStep
      defaultValues={{
        provider_type: 'individual',
        name: 'Test Professional',
        phone: '57654321',
        email: 'professional@example.mu',
      }}
      onSubmit={next}
    />,
  )
  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong')
  expect(next).not.toHaveBeenCalled()
})

it('rejects eight digits starting with a digit other than 5 before contacting the API', async () => {
  const request = vi.spyOn(client, 'apiRequest')
  renderWithProviders(
    <AccountStep
      defaultValues={{
        provider_type: 'individual',
        name: 'Test Professional',
        phone: '77654231',
        email: 'professional@example.mu',
      }}
      onSubmit={vi.fn()}
    />,
  )

  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))

  expect(await screen.findByRole('alert')).toHaveTextContent('Enter 8 digits starting with 5')
  expect(request).not.toHaveBeenCalled()
})

it('blocks the next step on a seven-digit WhatsApp number and continues after correction', async () => {
  const request = vi.spyOn(client, 'apiRequest').mockResolvedValue(undefined)
  const next = vi.fn()
  const user = userEvent.setup()
  renderWithProviders(
    <AccountStep
      defaultValues={{
        provider_type: 'individual',
        name: 'Test Professional',
        phone: '57654321',
        whatsapp_phone: '7079338',
        email: 'professional@example.mu',
      }}
      onSubmit={next}
    />,
  )

  await user.click(screen.getByRole('button', { name: 'Continue' }))

  expect(await screen.findByRole('alert')).toHaveTextContent('Enter 8 digits starting with 5')
  expect(screen.getByLabelText('WhatsApp number')).toHaveFocus()
  expect(request).not.toHaveBeenCalled()
  expect(next).not.toHaveBeenCalled()

  await user.clear(screen.getByLabelText('WhatsApp number'))
  await user.type(screen.getByLabelText('WhatsApp number'), '57079338')
  await user.click(screen.getByRole('button', { name: 'Continue' }))

  expect(next).toHaveBeenCalledOnce()
})

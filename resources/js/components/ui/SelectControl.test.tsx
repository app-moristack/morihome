import { fireEvent, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { expect, it, vi } from 'vitest'
import { renderWithProviders } from '@/test/renderWithProviders'
import { SelectField } from './Field'

it('searches options with Select2 and sends the selected value through React', async () => {
  const changed = vi.fn()

  function Example() {
    const [value, setValue] = useState('mason')
    return (
      <SelectField
        label="Service"
        value={value}
        className={value === 'mason' ? 'bg-white' : 'bg-ink-50'}
        onChange={(event) => {
          setValue(event.target.value)
          changed(event.target.value)
        }}
      >
        <option value="mason">Mason</option>
        <option value="tiler">Tiler</option>
        <option value="welder" disabled>
          Welder
        </option>
      </SelectField>
    )
  }

  const user = userEvent.setup()
  renderWithProviders(<Example />)

  fireEvent.mouseDown(screen.getByRole('combobox', { name: 'Service' }), { which: 1 })
  await user.type(screen.getByRole('searchbox'), 'til')
  const results = within(screen.getByRole('listbox'))
  expect(results.queryByRole('option', { name: 'Mason' })).not.toBeInTheDocument()
  await user.click(results.getByRole('option', { name: 'Tiler' }))

  expect(changed).toHaveBeenCalledExactlyOnceWith('tiler')
  expect(screen.getByRole('combobox', { name: 'Service' })).toHaveTextContent('Tiler')
  expect(screen.getByLabelText('Service', { selector: 'select' })).toHaveClass('select2-hidden-accessible')
})

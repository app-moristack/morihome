import jquery from 'jquery'
import installSelect2 from 'select2/dist/js/select2.js'
import { useImperativeHandle, useLayoutEffect, useRef, type ComponentPropsWithRef } from 'react'
import { useLocale } from '@/hooks/useLocale'
import { t } from '@/i18n'
import { cn } from '@/lib/cn'
import 'select2/dist/css/select2.css'
import '../../../css/select2.css'

type SelectControlProps = ComponentPropsWithRef<'select'> & {
  wrapperClassName?: string
}

export function SelectControl({ wrapperClassName, ref, className, ...props }: SelectControlProps) {
  const locale = useLocale()
  const elementRef = useRef<HTMLSelectElement>(null)
  const optionsKey = useRef('')
  useImperativeHandle(ref, () => elementRef.current!, [])

  useLayoutEffect(() => {
    const element = elementRef.current
    if (!element) return
    if (typeof jquery.fn.select2 !== 'function') installSelect2(window, jquery)
    const select = jquery(element)
    const key = JSON.stringify([
      locale,
      Array.from(element.options, (option) => [
        option.value,
        option.label,
        option.disabled,
        option.closest('optgroup')?.label,
      ]),
    ])

    if (optionsKey.current !== key) {
      if (select.hasClass('select2-hidden-accessible')) select.select2('destroy')
      select.select2({
        width: '100%',
        minimumResultsForSearch: 0,
        dropdownParent: jquery(element.closest('dialog') ?? document.body),
        language: {
          noResults: () => t('No matching options.'),
          searching: () => t('Searching…'),
        },
      })
      optionsKey.current = key
    }

    select.addClass('select2-hidden-accessible').trigger('change.select2')
    const control = select.data('select2').$selection
    const label = element.getAttribute('aria-label') ?? element.labels?.[0]?.textContent?.trim()
    if (label) control.attr('aria-label', label).removeAttr('aria-labelledby')

    for (const attribute of ['aria-describedby', 'aria-invalid', 'aria-required']) {
      const value = element.getAttribute(attribute)
      if (value === null) control.removeAttr(attribute)
      else control.attr(attribute, value)
    }
  })

  useLayoutEffect(() => {
    const element = elementRef.current
    if (!element) return
    const select = jquery(element)
    const form = element.form
    const syncReset = () => queueMicrotask(() => select.trigger('change.select2'))

    select.on('change.morihome', (event) => {
      if (!event.originalEvent) element.dispatchEvent(new Event('change', { bubbles: true }))
    })
    select.on('select2:open.morihome', () => {
      select.data('select2').$dropdown.find('input[role="searchbox"]').attr('aria-label', t('Search'))
    })
    form?.addEventListener('reset', syncReset)

    return () => {
      form?.removeEventListener('reset', syncReset)
      select.off('.morihome')
      if (select.hasClass('select2-hidden-accessible')) select.select2('destroy')
      optionsKey.current = ''
    }
  }, [])

  return (
    <span className={cn('site-select-control', wrapperClassName)}>
      <select {...props} ref={elementRef} className={cn('form-select', className)} />
    </span>
  )
}

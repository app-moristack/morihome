import { t, getFormatLocale } from '@/i18n'
import { useLocale } from '@/hooks/useLocale'
import { Check, MessageCircle, Smartphone } from 'lucide-react'
import type { Subscription } from '@/types/api'

const PAYMENT_NUMBER = '+23057079335'

type PaymentInstructionsProps = {
  subscriptions: Subscription[]
  preview?: boolean
}

export function PaymentInstructions({ subscriptions, preview = false }: PaymentInstructionsProps) {
  useLocale()
  const total = subscriptions.reduce(
    (sum, subscription) =>
      sum +
      (preview
        ? subscription.price_rupees
        : (subscription.membership?.requested_price_rupees ?? subscription.price_rupees)),
    0,
  )

  if (!preview && total === 0) return null

  return (
    <section
      className="rounded-xl border border-brand-300 bg-brand-50 p-4"
      aria-label={t(preview ? 'How to pay' : 'Payment procedure')}
    >
      <h3 className="font-bold text-ink-900">
        {t(preview ? 'How to pay' : 'Complete payment to activate your request')}
      </h3>
      {total > 0 && (
        <p className="mt-1 text-sm text-ink-600">
          {t(preview ? 'Selected plan total:' : 'Total:')}{' '}
          <strong className="text-ink-900">Rs {total.toLocaleString(getFormatLocale())}</strong>
        </p>
      )}
      <ol className="mt-3 grid gap-3 text-sm text-ink-700">
        {preview && (
          <li className="flex gap-3">
            <Check className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden />
            {t('Submit your subscription request first, then use the amount shown on the saved request.')}
          </li>
        )}
        <li className="flex gap-3">
          <Smartphone className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden />
          <span>
            {t('Send the full amount by')} <strong>Juice</strong> {t('to')}{' '}
            <a className="font-bold underline" href={`tel:${PAYMENT_NUMBER}`}>
              {PAYMENT_NUMBER}
            </a>
            .
          </span>
        </li>
        <li className="flex gap-3">
          <MessageCircle className="mt-0.5 size-5 shrink-0 text-success" aria-hidden />
          <span>
            {t('Send your proof of payment on WhatsApp to')}{' '}
            <a
              className="font-bold underline"
              href={`https://wa.me/${PAYMENT_NUMBER.replace('+', '')}`}
              target="_blank"
              rel="noreferrer"
            >
              {PAYMENT_NUMBER}
            </a>
            . {t('Include your account email and the services and plans you requested in the message.')}
          </span>
        </li>
      </ol>
      <p className="mt-3 text-xs font-medium text-ink-500">
        {t('An admin will verify the payment, set the start and end dates, and activate the subscription.')}
      </p>
    </section>
  )
}

import { ArrowLeft } from 'lucide-react'
import { Link, Outlet } from 'react-router'
import { useLocale } from '@/hooks/useLocale'
import { t } from '@/i18n'

export function ProviderSubpageLayout() {
  useLocale()

  return (
    <>
      <div className="container-page max-w-3xl pt-4">
        <Link
          to="/dashboard"
          className="inline-flex min-h-11 items-center gap-2 rounded-full border border-ink-200 px-4 text-sm font-semibold text-ink-900 hover:bg-ink-50 focus-visible:ring-2 focus-visible:ring-brand-500"
        >
          <ArrowLeft className="size-4" aria-hidden />
          {t('Back to dashboard')}
        </Link>
      </div>
      <Outlet />
    </>
  )
}

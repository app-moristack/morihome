import { t } from '@/i18n'
import { useLocale } from '@/hooks/useLocale'
import { useMutation } from '@tanstack/react-query'
import { apiRequest } from '@/api/client'
import { Button } from '@/components/ui/Button'
import { Navigate, Outlet, useLocation } from 'react-router'
import { Spinner } from '@/components/ui/Spinner'
import { useAuth } from '@/hooks/useAuth'

function useGuardState() {
  const { isLoading, isAuthenticated } = useAuth()
  const location = useLocation()

  return { isLoading, isAuthenticated, redirectTo: `/login?next=${encodeURIComponent(location.pathname)}` }
}

function VerifyEmailNotice({ email }: { email: string | null }) {
  const resend = useMutation({
    mutationFn: () => apiRequest<void>('/email/verification-notification', { method: 'POST' }),
  })

  return (
    <main className="container-page py-12">
      <div className="card mx-auto grid max-w-xl gap-4 p-6">
        <h1 className="text-2xl font-extrabold">{t('Verify your email address')}</h1>
        <p>
          {t('Open the verification link we sent to {email} to access your dashboard.', {
            email: email ?? '',
          })}
        </p>
        {resend.isSuccess && <p role="status">{t('A new verification link has been sent.')}</p>}
        {resend.isError && (
          <p role="alert" className="text-danger">
            {t('Could not send a verification link. Try again in a few minutes.')}
          </p>
        )}
        <Button
          type="button"
          isLoading={resend.isPending}
          className="justify-self-start"
          onClick={() => resend.mutate()}
        >
          {t('Resend verification email')}
        </Button>
      </div>
    </main>
  )
}

export function RequireProvider() {
  useLocale()
  const { isProvider, user } = useAuth()
  const { isLoading, isAuthenticated, redirectTo } = useGuardState()

  if (isLoading) {
    return <Spinner label={t('Checking your account')} />
  }

  if (!isAuthenticated) {
    return <Navigate to={redirectTo} replace />
  }

  if (isProvider && user?.needs_email_verification) {
    return <VerifyEmailNotice email={user.email} />
  }

  return isProvider ? <Outlet /> : <Navigate to="/" replace />
}

export function RequireAdmin() {
  useLocale()
  const { isAdmin } = useAuth()
  const { isLoading, isAuthenticated, redirectTo } = useGuardState()

  if (isLoading) {
    return <Spinner label={t('Checking your account')} />
  }

  if (!isAuthenticated) {
    return <Navigate to={redirectTo} replace />
  }

  return isAdmin ? <Outlet /> : <Navigate to="/" replace />
}

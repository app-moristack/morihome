import { useState } from 'react'
import { ArrowRight, Check, House, KeyRound, Wrench } from 'lucide-react'
import { Link } from 'react-router'
import { useLocale } from '@/hooks/useLocale'
import { useSubscriptions } from '@/hooks/useSearchQueries'
import { t } from '@/i18n'
import { planLabel } from '@/i18n/labels'
import { planFeatures } from '@/lib/planFeatures'

const CATEGORIES = [
  { category: 'services', label: 'Services', icon: Wrench },
  { category: 'rental', label: 'Rental', icon: KeyRound },
  { category: 'sales', label: 'Sales', icon: House },
] as const

export function SubscriptionPlans() {
  useLocale()
  const { data: plans = [], isLoading, isError, refetch } = useSubscriptions()
  const [activeCategory, setActiveCategory] = useState<(typeof CATEGORIES)[number]['category']>('services')

  return (
    <section className="container-page py-8" aria-labelledby="professional-plans-title">
      <h2 id="professional-plans-title" className="mb-5 text-2xl font-extrabold">
        {t('View our subscriptions')}
      </h2>
      <div
        className="mb-5 inline-flex flex-wrap gap-1 rounded-xl bg-ink-100 p-1"
        role="tablist"
        aria-labelledby="professional-plans-title"
      >
        {CATEGORIES.map(({ category, label }, index) => (
          <button
            key={category}
            id={'professional-plans-tab-' + category}
            type="button"
            role="tab"
            aria-selected={activeCategory === category}
            aria-controls={'professional-plans-' + category}
            tabIndex={activeCategory === category ? 0 : -1}
            className="min-h-11 rounded-lg px-4 text-sm font-bold text-ink-700 hover:bg-white aria-selected:bg-brand-400 aria-selected:text-ink-950"
            onClick={() => setActiveCategory(category)}
            onKeyDown={(event) => {
              const destinations: Record<string, number> = {
                ArrowLeft: (index + CATEGORIES.length - 1) % CATEGORIES.length,
                ArrowRight: (index + 1) % CATEGORIES.length,
                Home: 0,
                End: CATEGORIES.length - 1,
              }
              const nextIndex = destinations[event.key]
              if (nextIndex === undefined) return
              const nextCategory = CATEGORIES[nextIndex]?.category
              if (!nextCategory) return
              event.preventDefault()
              setActiveCategory(nextCategory)
              document.getElementById('professional-plans-tab-' + nextCategory)?.focus()
            }}
          >
            {t(label)}
          </button>
        ))}
      </div>
      {isLoading && <p role="status">{t('Loading subscriptions')}</p>}
      {isError && (
        <div role="alert">
          <p>{t('Could not load subscriptions.')}</p>
          <button type="button" className="underline" onClick={() => void refetch()}>
            {t('Try again')}
          </button>
        </div>
      )}
      {CATEGORIES.map(({ category, icon: Icon }) => (
        <div
          key={category}
          id={'professional-plans-' + category}
          role="tabpanel"
          aria-labelledby={'professional-plans-tab-' + category}
          hidden={activeCategory !== category}
          tabIndex={0}
        >
          <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {plans
              .filter((plan) => plan.category === category)
              .map((plan) => {
                const free = plan.tier === 'free'
                return (
                  <article key={plan.id} className={`pro-plan-card ${free ? '' : 'business-plan'}`}>
                    <span className="mb-4 self-start rounded-full bg-ink-100 px-3 py-1 text-xs font-bold">
                      {t(free ? 'Individuals & Self-Employed' : 'Individuals & Businesses')}
                    </span>
                    <header>
                      <span className={`pro-plan-icon ${free ? 'free' : ''}`}>
                        <Icon aria-hidden />
                      </span>
                      <div>
                        <h3 className="text-lg font-extrabold">{planLabel(plan.name)}</h3>
                        <strong className={free ? 'free-price' : ''}>
                          {free ? t('Free') : `Rs ${plan.price_rupees}`}
                        </strong>
                        {plan.duration_months && (
                          <span className="text-sm text-ink-500">
                            / {plan.duration_months} {t('months')}
                          </span>
                        )}
                      </div>
                    </header>
                    <p>{planLabel(plan.description)}</p>
                    <ul className="pro-benefit-list">
                      {planFeatures(plan).map((feature) => (
                        <li key={feature}>
                          <span className={free ? '' : 'business-check'}>
                            <Check aria-hidden />
                          </span>
                          <span>{feature}</span>
                        </li>
                      ))}
                    </ul>
                  </article>
                )
              })}
          </div>
        </div>
      ))}
      <div className="mt-6 flex justify-center">
        <Link to="/register" className="pro-plan-button px-8">
          {t('Join now')}
          <ArrowRight aria-hidden />
        </Link>
      </div>
    </section>
  )
}

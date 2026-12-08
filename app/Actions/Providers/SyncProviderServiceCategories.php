<?php

namespace App\Actions\Providers;

use App\Enums\SubscriptionTier;
use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Support\SubscriptionEntitlements;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class SyncProviderServiceCategories
{
    public function __construct(private readonly SubscriptionEntitlements $entitlements) {}

    public function handle(Provider $provider, array $categories): void
    {
        $normalized = $this->normalize($categories);

        $membership = $this->entitlements->forServiceSelection($provider->user, lockForUpdate: true);
        $limit = $membership?->subscription->active_item_limit ?? 0;
        if (count($normalized) > $limit) {
            throw ValidationException::withMessages([
                'service_categories' => __('messages.service_selection_limit', ['limit' => $limit]),
            ]);
        }

        $activeIds = ServiceCategory::query()
            ->whereIn('id', array_keys($normalized))
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if (count($activeIds) !== count($normalized)) {
            throw new UnprocessableEntityHttpException(__('provider.unknown_service_category'));
        }

        $existing = $provider->serviceCategories()->get()->keyBy('id');
        $currentId = $membership?->id;
        $paidMembershipIds = $currentId !== null && $membership->subscription->tier === SubscriptionTier::Free
            ? $provider->user->subscriptions()->where('tier', '!=', SubscriptionTier::Free->value)
                ->pluck('subscription_user.id')->all()
            : [];

        foreach ($normalized as $id => &$attributes) {
            $previous = $existing->get($id)?->pivot;
            if (in_array($previous?->subscription_user_id, $paidMembershipIds, true)) {
                throw ValidationException::withMessages([
                    'service_categories' => __('messages.paid_reactivation_required'),
                ]);
            }

            $attributes['specialty'] ??= $previous?->specialty;
            $attributes['subscription_user_id'] = $currentId;
        }
        unset($attributes);

        $remove = $existing->filter(fn (ServiceCategory $category): bool => ($category->pivot->subscription_user_id === null || $category->pivot->subscription_user_id === $currentId)
            && ! array_key_exists($category->id, $normalized)
        )->keys()->all();

        $provider->serviceCategories()->syncWithoutDetaching($normalized);
        $provider->serviceCategories()->detach($remove);
    }

    private function normalize(array $categories): array
    {
        $normalized = [];

        foreach ($categories as $index => $category) {
            $id = (int) (is_array($category) ? $category['id'] : $category);

            $normalized[$id] = [
                'specialty' => is_array($category) ? ($category['specialty'] ?? null) : null,
                'is_primary' => is_array($category)
                    ? (bool) ($category['is_primary'] ?? false)
                    : $index === 0,
            ];
        }

        return $normalized;
    }
}

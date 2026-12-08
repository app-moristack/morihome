<?php

namespace App\Actions\Subscriptions;

use App\Enums\SubscriptionTier;
use App\Models\PropertyListing;
use App\Support\SubscriptionEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RestoreSubscribedContent
{
    public function __construct(private readonly SubscriptionEntitlements $entitlements) {}

    public function handle(PropertyListing $listing): PropertyListing
    {
        return DB::transaction(function () use ($listing): PropertyListing {
            $membership = $this->entitlements->activeFor($listing->provider->user, $listing->purpose, lockForUpdate: true);

            if ($membership === null) {
                throw ValidationException::withMessages([
                    'purpose' => __('messages.active_subscription', ['category' => $listing->purpose->label()]),
                ]);
            }

            $listing->refresh()->load('membership.subscription');
            if ($listing->isPubliclyListed()) {
                return $listing;
            }

            abort_unless($listing->status === 'published', 422);

            if ($listing->membership->subscription->tier !== SubscriptionTier::Free
                && $membership->subscription->tier === SubscriptionTier::Free) {
                throw ValidationException::withMessages(['purpose' => __('messages.paid_reactivation_required')]);
            }

            $used = $listing->provider->propertyListings()->usingSlots($membership)->count();
            if ($used >= $membership->subscription->active_item_limit) {
                throw ValidationException::withMessages([
                    'purpose' => __('messages.listing_limit', [
                        'plan' => $membership->subscription->name,
                        'limit' => $membership->subscription->active_item_limit,
                    ]),
                ]);
            }

            $duration = $membership->subscription->item_duration_months;
            $listing->forceFill([
                'subscription_user_id' => $membership->id,
                'expires_at' => $duration === null ? null : now()->addMonthsNoOverflow($duration),
            ])->save();

            return $listing;
        });
    }
}

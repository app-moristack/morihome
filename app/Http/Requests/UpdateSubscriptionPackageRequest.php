<?php

namespace App\Http\Requests;

use App\Enums\SubscriptionCategory;
use App\Enums\SubscriptionTier;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSubscriptionPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $subscription = $this->route('subscription');
        $isFree = $subscription->tier === SubscriptionTier::Free;
        $isService = $subscription->category === SubscriptionCategory::Services;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'max:2000'],
            'price_rupees' => ['sometimes', 'required', 'integer', $isFree ? 'in:0' : 'between:1,4294967295'],
            'duration_months' => $isFree ? ['missing'] : ['sometimes', 'required', 'integer', 'between:1,255'],
            'active_item_limit' => ['sometimes', 'required', 'integer', 'between:1,65535'],
            'photos_per_item_limit' => ['sometimes', 'required', 'integer', 'between:1,65535'],
            'item_duration_months' => $isService ? ['missing'] : ['sometimes', 'required', 'integer', 'between:1,255'],
            'business_verification_eligible' => ['sometimes', 'required', 'boolean'],
            'priority_in_search' => ['sometimes', 'required', 'boolean'],
            'featured_items' => ['sometimes', 'required', 'boolean'],
            'homepage_exposure' => ['sometimes', 'required', 'boolean'],
        ];
    }
}

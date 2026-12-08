<?php

namespace App\Actions\Providers;

use App\Models\Provider;
use App\Models\ProviderPortfolioImage;
use App\Services\WebpImageStorage;
use App\Support\SubscriptionEntitlements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class StorePortfolioImage
{
    public function __construct(private WebpImageStorage $images, private SubscriptionEntitlements $entitlements) {}

    public function handle(Provider $provider, int $serviceCategoryId, UploadedFile $file, ?string $caption = null): ProviderPortfolioImage
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($provider, $serviceCategoryId, $file, $caption, &$storedPath): ProviderPortfolioImage {
                $membership = $this->entitlements->forServiceSelection($provider->user, lockForUpdate: true);
                $service = $provider->serviceCategories()
                    ->whereKey($serviceCategoryId)
                    ->where('service_categories.is_active', true)
                    ->first();

                if ($membership === null || $service === null
                    || ($service->pivot->subscription_user_id !== null && $service->pivot->subscription_user_id !== $membership->id)) {
                    throw ValidationException::withMessages([
                        'service_category_id' => __('messages.service_photo_subscription'),
                    ]);
                }

                $limit = $membership->subscription->photos_per_item_limit;
                if ($provider->portfolioImages()->where('service_category_id', $serviceCategoryId)->count() >= $limit) {
                    throw ValidationException::withMessages([
                        'image' => __('messages.photo_limit', ['plan' => $membership->subscription->name, 'limit' => $limit]),
                    ]);
                }

                $stored = $this->images->store($file->getRealPath(), 'providers/'.$provider->id.'/portfolio');
                $storedPath = $stored['path'];

                return $provider->portfolioImages()->create([
                    ...$stored,
                    'service_category_id' => $serviceCategoryId,
                    'caption' => $caption,
                    'sort_order' => (int) $provider->portfolioImages()->max('sort_order') + 10,
                ]);
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('public')->delete($storedPath);
            }

            throw $exception;
        }
    }
}

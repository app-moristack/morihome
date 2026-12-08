<?php

namespace App\Http\Resources;

use App\Enums\SubscriptionCategory;
use App\Models\ProviderPortfolioImage;
use App\Support\SubscriptionEntitlements;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class PublicProviderResource extends JsonResource
{
    private const APPROXIMATE_COORDINATE_PRECISION = 2;

    public function toArray(Request $request): array
    {
        $approximate = $this->coordinates()->obfuscated(self::APPROXIMATE_COORDINATE_PRECISION);
        $whatsapp = $this->whatsappNumber();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'provider_type' => $this->provider_type->value,
            'provider_type_label' => $this->provider_type->label(),
            'description' => $this->description,
            'locality' => $this->locality,
            'service_areas' => $this->service_areas,
            'approximate_latitude' => $approximate->latitude,
            'approximate_longitude' => $approximate->longitude,
            'distance_km' => $this->when(
                isset($this->distance_km),
                fn () => round((float) $this->distance_km, 1),
            ),
            'phone' => $this->phone,
            'whatsapp_number' => $whatsapp?->whatsappDigits(),
            'whatsapp_display' => $whatsapp?->format(),
            'email' => $this->email,
            'website' => $this->website,
            'social_links' => $this->social_links,
            'logo_url' => $this->logoUrl(),
            'cover_url' => $this->coverUrl(),
            'is_verified' => $this->is_verified,
            'is_featured' => $this->is_featured,
            'approved_at' => $this->approved_at?->toDateString(),
            'service_categories' => ServiceCategoryResource::collection($this->whenLoaded('publicServiceCategories')),
            'portfolio_images' => PortfolioImageResource::collection($this->whenLoaded('portfolioImages', fn () => $this->visiblePortfolioImages())),
            'opening_hours' => OpeningHourResource::collection($this->whenLoaded('openingHours')),
        ];
    }

    /** @return Collection<int, ProviderPortfolioImage> */
    private function visiblePortfolioImages(): Collection
    {
        if ($this->portfolioImages->every(fn (ProviderPortfolioImage $image) => $image->service_category_id === null)) {
            return $this->portfolioImages;
        }

        $membership = app(SubscriptionEntitlements::class)->activeFor($this->user, SubscriptionCategory::Services);
        $limit = $membership?->subscription->photos_per_item_limit ?? 0;
        $categories = $this->publicServiceCategories->where('is_active', true)->modelKeys();
        $shown = [];

        return $this->portfolioImages->filter(function (ProviderPortfolioImage $image) use ($categories, $limit, &$shown): bool {
            $category = $image->service_category_id;

            if ($category === null) {
                return true;
            }

            if (! in_array($category, $categories, true) || ($shown[$category] ?? 0) >= $limit) {
                return false;
            }

            $shown[$category] = ($shown[$category] ?? 0) + 1;

            return true;
        })->values();
    }
}

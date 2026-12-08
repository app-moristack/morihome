<?php

namespace App\Models;

use App\Enums\SubscriptionCategory;
use Database\Factories\PropertyListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PropertyListing extends Model
{
    /** @use HasFactory<PropertyListingFactory> */
    use HasFactory;

    use SoftDeletes;

    public const TYPES = [
        'house',
        'apartment',
        'villa',
        'studio',
        'duplex',
        'townhouse',
        'penthouse',
        'bungalow',
        'guest_house',
        'hotel',
        'land',
        'residential_land',
        'agricultural_land',
        'commercial_land',
        'commercial',
        'office',
        'retail',
        'building',
        'warehouse',
        'other',
    ];

    public const AMENITIES = ['parking', 'pool', 'garden', 'balcony', 'air_conditioning', 'security', 'lift', 'pet_friendly'];

    protected $fillable = [
        'purpose',
        'property_type',
        'title',
        'description',
        'website',
        'price_rupees',
        'bedrooms',
        'bathrooms',
        'area_sqm',
        'is_furnished',
        'amenities',
        'address',
        'locality',
        'latitude',
        'longitude',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'purpose' => SubscriptionCategory::class,
            'price_rupees' => 'integer',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'area_sqm' => 'float',
            'is_furnished' => 'boolean',
            'amenities' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->whereHas('membership', fn (Builder $query) => $query
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->whereHas('subscription', fn (Builder $query) => $query->where('is_active', true)));
    }

    public function scopeUsingSlots(Builder $query, SubscriptionUser $membership): Builder
    {
        return $query->where('subscription_user_id', $membership->id)
            ->whereIn('status', ['draft', 'published'])
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
    }

    public function isPubliclyListed(): bool
    {
        return $this->status === 'published'
            && ($this->expires_at === null || $this->expires_at->greaterThanOrEqualTo(now()))
            && $this->membership?->isActive()
            && $this->membership->subscription->is_active;
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(SubscriptionUser::class, 'subscription_user_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(PropertyListingImage::class)->orderBy('sort_order');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}

<?php

namespace Tests\Feature\Property;

use App\Enums\ProviderType;
use App\Models\PropertyListing;
use App\Models\Provider;
use App\Models\Subscription;
use App\Models\SubscriptionUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\FakeImage;
use Tests\TestCase;

class PropertyListingEntitlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_plus_allows_only_three_active_sale_listings(): void
    {
        $provider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $this->activate($provider, 'sales-plus');

        foreach (range(1, 3) as $number) {
            $this->loginAs($provider->user)
                ->postJson('/api/v1/provider/property-listings', $this->payload([
                    'title' => 'Sale property number '.$number,
                ]))
                ->assertCreated();
        }

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload([
                'title' => 'Fourth sale property',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('purpose');

        $this->assertDatabaseCount('property_listings', 3);
    }

    #[TestWith(['rental'])]
    #[TestWith(['sales'])]
    public function test_a_lower_paid_property_plan_can_only_reactivate_listings_up_to_its_limit(string $category): void
    {
        $provider = Provider::factory()->ofType(ProviderType::Individual)->create();
        $old = $this->activate($provider, $category.'-pro');
        $listings = PropertyListing::factory()->count(4)->create([
            'provider_id' => $provider->id,
            'subscription_user_id' => $old->id,
            'purpose' => $category,
            'status' => 'published',
        ]);
        $old->update(['ends_at' => now()->subSecond()]);

        $this->getJson('/api/v1/properties/search?purpose='.$category)->assertOk()->assertJsonCount(0, 'data');
        $this->loginAs($provider->user)->postJson('/api/v1/provider/property-listings/'.$listings[0]->slug.'/reactivate')
            ->assertUnprocessable()->assertJsonValidationErrors('purpose');

        $current = $this->activate($provider, $category.'-plus');
        foreach ($listings->slice(1) as $listing) {
            $this->postJson('/api/v1/provider/property-listings/'.$listing->slug.'/reactivate')
                ->assertOk()->assertJsonPath('data.is_publicly_listed', true);
        }

        $this->postJson('/api/v1/provider/property-listings/'.$listings[0]->slug.'/reactivate')
            ->assertUnprocessable()->assertJsonValidationErrors('purpose');
        $this->assertSame(3, PropertyListing::where('subscription_user_id', $current->id)->count());
        $this->assertSame($old->id, $listings[0]->refresh()->subscription_user_id);
        $this->getJson('/api/v1/properties/search?purpose='.$category)->assertOk()->assertJsonCount(3, 'data');
    }

    #[TestWith(['rental', 'guest_house'])]
    #[TestWith(['sales', 'studio'])]
    public function test_common_property_types_and_website_links_are_available_on_public_listings(string $purpose, string $type): void
    {
        $provider = Provider::factory()->approved()->create();
        $this->activate($provider, $purpose.'-plus');
        $website = 'https://example.com/properties/details';
        $payload = $this->payload(['purpose' => $purpose, 'property_type' => $type]);

        $this->loginAs($provider->user)->postJson('/api/v1/provider/property-listings', [
            ...$payload,
            'website' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors('website');

        $slug = $this->postJson('/api/v1/provider/property-listings', [
            ...$payload,
            'website' => $website,
        ])->assertCreated()->assertJsonPath('data.website', $website)->json('data.slug');

        $this->getJson('/api/v1/properties/'.$slug)
            ->assertOk()->assertJsonPath('data.property_type', $type)->assertJsonPath('data.website', $website);
        $this->getJson('/api/v1/properties/search?purpose='.$purpose.'&property_type='.$type)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $slug);
    }

    public function test_listing_creation_requires_an_active_matching_subscription(): void
    {
        $provider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $this->activate($provider, 'rental-plus');

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('purpose');

        $this->assertDatabaseCount('property_listings', 0);
    }

    #[TestWith(['rental-free', 'rental', 3])]
    #[TestWith(['rental-plus', 'rental', 10])]
    #[TestWith(['rental-pro', 'rental', 15])]
    #[TestWith(['sales-free', 'sales', 3])]
    #[TestWith(['sales-plus', 'sales', 10])]
    #[TestWith(['sales-pro', 'sales', 15])]
    public function test_property_photo_uploads_and_public_galleries_respect_package_limits(string $slug, string $category, int $limit): void
    {
        Storage::fake('public');
        $provider = Provider::factory()->approved()->create();
        $membership = $this->activate($provider, $slug);
        $listing = $provider->propertyListings()->make([
            'purpose' => $category,
            'property_type' => 'house',
            'title' => 'Photo limit test property',
            'description' => 'A sufficiently detailed description for the test property listing.',
            'price_rupees' => 6500000,
            'address' => '10 Royal Road, Port Louis',
            'locality' => 'Port Louis',
            'latitude' => -20.1609,
            'longitude' => 57.5012,
        ]);
        $listing->forceFill([
            'subscription_user_id' => $membership->id,
            'slug' => 'photo-limit-test-property',
            'status' => 'published',
        ])->save();
        $listing->images()->createMany(array_map(
            fn (int $number): array => [
                'path' => 'property-listings/existing-'.$number.'.webp',
                'sort_order' => $number * 10,
            ],
            range(1, $limit - 1),
        ));

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/property-listings/'.$listing->slug.'/images', [
                'image' => FakeImage::upload('allowed.png', 1200, 800),
            ])
            ->assertCreated();

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/property-listings/'.$listing->slug.'/images', [
                'image' => FakeImage::upload('extra.png', 1200, 800),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertDatabaseCount('property_listing_images', $limit);
        $listing->images()->create(['path' => 'property-listings/preserved.webp', 'sort_order' => 1000]);
        $this->getJson('/api/v1/properties/'.$listing->slug)
            ->assertOk()->assertJsonCount($limit, 'data.images');
        $this->getJson('/api/v1/provider/property-listings')
            ->assertOk()->assertJsonCount($limit + 1, 'data.0.images');
    }

    public function test_public_search_returns_only_properties_with_a_current_subscription(): void
    {
        $activeProvider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $this->activate($activeProvider, 'sales-plus');

        $this->loginAs($activeProvider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload())
            ->assertCreated();

        $expiredProvider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $expiredMembership = SubscriptionUser::create([
            'user_id' => $expiredProvider->user_id,
            'subscription_id' => Subscription::query()->where('slug', 'sales-plus')->firstOrFail()->id,
            'starts_at' => now()->subYear(),
            'ends_at' => now()->subDay(),
        ]);
        $expiredListing = $expiredProvider->propertyListings()->make($this->payload([
            'title' => 'Expired membership property',
        ]));
        $expiredListing->forceFill([
            'subscription_user_id' => $expiredMembership->id,
            'slug' => 'expired-membership-property',
            'status' => 'published',
            'published_at' => now(),
        ])->save();

        $this->getJson('/api/v1/properties/search?purpose=sales')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Modern family home in Port Louis')
            ->assertJsonPath('data.0.photo_limit', 10);
    }

    public function test_featured_property_search_only_returns_plans_with_featured_placement(): void
    {
        $featuredProvider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $this->activate($featuredProvider, 'sales-plus');
        $this->loginAs($featuredProvider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload([
                'title' => 'Featured sale property',
            ]))
            ->assertCreated();

        $standardProvider = Provider::factory()->ofType(ProviderType::Individual)->create();
        $this->activate($standardProvider, 'sales-free');
        $this->loginAs($standardProvider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload([
                'title' => 'Standard sale property',
            ]))
            ->assertCreated();

        $this->getJson('/api/v1/properties/search?purpose=sales&featured_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Featured sale property');
    }

    public function test_public_property_search_filters_by_type_and_maximum_budget(): void
    {
        $provider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $this->activate($provider, 'sales-plus');

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload([
                'title' => 'House within budget',
                'price_rupees' => 6500000,
            ]))
            ->assertCreated();
        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/property-listings', $this->payload([
                'property_type' => 'apartment',
                'title' => 'Apartment above budget',
                'price_rupees' => 8500000,
            ]))
            ->assertCreated();

        $this->getJson('/api/v1/properties/search?purpose=sales&property_type=house&max_price=7000000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'House within budget');
    }

    public function test_property_attributes_and_all_selected_amenities_are_filtered_on_the_server(): void
    {
        $provider = Provider::factory()->ofType(ProviderType::Agency)->create();
        $this->activate($provider, 'sales-plus');
        foreach ([
            ['title' => 'Matching furnished home', 'is_furnished' => true, 'amenities' => ['pool', 'parking']],
            ['title' => 'Home missing parking', 'is_furnished' => true, 'amenities' => ['pool']],
            ['title' => 'Unfurnished small home', 'is_furnished' => false, 'bedrooms' => 1, 'bathrooms' => 1, 'area_sqm' => 50, 'amenities' => ['pool', 'parking']],
        ] as $attributes) {
            $this->loginAs($provider->user)
                ->postJson('/api/v1/provider/property-listings', $this->payload($attributes))
                ->assertCreated()
                ->assertJsonPath('data.amenities', $attributes['amenities']);
        }
        $this->getJson('/api/v1/properties/search?purpose=sales&bedrooms=3&bathrooms=2&min_area=100&is_furnished=1&amenities[]=pool&amenities[]=parking')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Matching furnished home');
        $this->getJson('/api/v1/properties/search?purpose=sales&is_furnished=0')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Unfurnished small home');
        foreach (['bedrooms=4', 'bathrooms=3', 'min_area=200'] as $filter) {
            $this->getJson('/api/v1/properties/search?'.$filter)
                ->assertOk()->assertJsonCount(0, 'data');
        }
    }

    public function test_property_filter_validation_rejects_invalid_attributes(): void
    {
        $this->getJson('/api/v1/properties/search?bathrooms=-1&min_area=-1&is_furnished=maybe&amenities[]=unknown')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bathrooms', 'min_area', 'is_furnished', 'amenities.0']);
    }

    private function activate(Provider $provider, string $slug): SubscriptionUser
    {
        $subscription = Subscription::query()->where('slug', $slug)->firstOrFail();

        return SubscriptionUser::create([
            'user_id' => $provider->user_id,
            'subscription_id' => $subscription->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(6),
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'purpose' => 'sales',
            'property_type' => 'house',
            'title' => 'Modern family home in Port Louis',
            'description' => 'A bright and spacious family home close to shops and public transport.',
            'price_rupees' => 6500000,
            'bedrooms' => 3,
            'bathrooms' => 2,
            'area_sqm' => 185,
            'is_furnished' => false,
            'address' => '10 Royal Road, Port Louis',
            'locality' => 'Port Louis',
            'latitude' => -20.1609,
            'longitude' => 57.5012,
        ], $overrides);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ProviderType;
use App\Enums\UserRole;
use App\Models\Provider;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionPackageManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_changes_the_catalog_price_without_changing_a_pending_request_amount(): void
    {
        $plan = Subscription::query()->where('slug', 'services-plus')->firstOrFail();
        $provider = Provider::factory()->ofType(ProviderType::Individual)->create();
        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/subscriptions', ['subscription_ids' => [$plan->id]])
            ->assertCreated()
            ->assertJsonPath('data.0.membership.requested_price_rupees', 499);

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->loginAs($admin)->getJson('/api/v1/admin/subscription-packages')
            ->assertOk()
            ->assertJsonCount(9, 'data');
        $this->patchJson('/api/v1/admin/subscription-packages/'.$plan->id, [
            'name' => 'Services Plus Updated',
            'price_rupees' => 599,
            'active_item_limit' => 6,
            'homepage_exposure' => true,
        ])->assertOk()->assertJsonPath('data.price_rupees', 599);

        $this->getJson('/api/v1/subscriptions')->assertOk()->assertJsonFragment([
            'slug' => 'services-plus',
            'name' => 'Services Plus Updated',
            'price_rupees' => 599,
            'active_item_limit' => 6,
            'homepage_exposure' => true,
        ]);
        $this->getJson('/api/v1/admin/subscriptions')
            ->assertOk()
            ->assertJsonPath('data.0.requested_price_rupees', 499);
    }

    public function test_package_editor_rejects_non_admins_and_invalid_prices(): void
    {
        $plan = Subscription::query()->where('slug', 'services-free')->firstOrFail();
        $path = '/api/v1/admin/subscription-packages/'.$plan->id;
        $this->patchJson($path, ['price_rupees' => 100])->assertUnauthorized();

        $provider = Provider::factory()->create();
        $this->loginAs($provider->user)->patchJson($path, ['name' => 'Changed'])->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->loginAs($admin)->patchJson($path, ['price_rupees' => 100, 'active_item_limit' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price_rupees', 'active_item_limit']);
        $this->assertSame(0, $plan->refresh()->price_rupees);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Enums\ApprovalStatus;
use App\Enums\UserRole;
use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ProviderRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_step_rejects_invalid_whatsapp_without_creating_a_user(): void
    {
        $this->postJson('/api/v1/register/validate-account', [
            'provider_type' => 'individual', 'name' => 'Test Professional',
            'phone' => '57654321', 'whatsapp_phone' => '7079338',
        ])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_phone');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_account_step_accepts_valid_details_without_creating_a_user(): void
    {
        $this->postJson('/api/v1/register/validate-account', [
            'provider_type' => 'individual', 'name' => 'Test Professional',
            'phone' => '57654321', 'email' => 'pro@example.mu', 'whatsapp_phone' => '57654322',
        ])->assertNoContent();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_account_step_checks_normalized_phone_uniqueness(): void
    {
        User::factory()->create(['phone' => '+23057654321']);

        $this->postJson('/api/v1/register/validate-account', [
            'provider_type' => 'individual', 'name' => 'Test Professional',
            'phone' => '57654321',
        ])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_email_is_required_and_new_providers_must_follow_the_signed_verification_link(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/register', $this->payload(['email' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/register', $this->payload())
            ->assertCreated()->assertJsonPath('data.needs_email_verification', true);
        $user = User::firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->getJson('/api/v1/provider/profile')->assertForbidden();
        $this->postJson('/api/v1/email/verification-notification')->assertNoContent();

        $this->get('/email/verify/'.$user->id.'/'.sha1($user->email))->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]))->assertRedirect('/dashboard');

        $this->loginAs($user->refresh())->getJson('/api/v1/provider/profile')->assertOk();
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_accounts_cannot_share_email_or_reuse_each_others_phone_or_whatsapp_numbers(): void
    {
        $existing = Provider::factory()->create(['whatsapp_phone' => '+23057876543']);
        $this->postJson('/api/v1/register', $this->payload([
            'email' => strtoupper($existing->user->email),
            'phone' => '57876543',
            'whatsapp_phone' => substr($existing->user->phone, -8),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone', 'whatsapp_phone']);

        $other = Provider::factory()->create();
        $this->loginAs($other->user)->putJson('/api/v1/provider/profile', [
            'whatsapp_phone' => '5787 6543',
        ])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_phone');

        $this->assertDatabaseCount('users', 2);
    }

    public function test_registration_accepts_an_eight_character_password(): void
    {
        $this->postJson('/api/v1/register', $this->payload([
            'password' => 'Abcdef12',
            'password_confirmation' => 'Abcdef12',
        ]))->assertCreated();

        $this->assertTrue(Hash::check('Abcdef12', User::firstOrFail()->password));
    }

    public function test_registration_rejects_a_seven_character_password(): void
    {
        $this->postJson('/api/v1/register', $this->payload([
            'password' => 'Abcdef1',
            'password_confirmation' => 'Abcdef1',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_provider_can_register_with_the_mandatory_fields_only(): void
    {
        $response = $this->postJson('/api/v1/register', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.provider.approval_status', 'draft')
            ->assertJsonPath('data.subscriptions.0.membership.state', 'awaiting_approval');

        $this->assertDatabaseHas('users', ['phone' => '+23057654321']);
        $this->assertDatabaseHas('providers', ['name' => 'Jean Plombier', 'locality' => 'Port Louis']);
        $this->assertDatabaseHas('subscription_user', ['starts_at' => null, 'ends_at' => null]);
    }

    public function test_a_new_provider_starts_as_a_draft_and_is_not_public(): void
    {
        $this->postJson('/api/v1/register', $this->payload())->assertCreated();

        $provider = Provider::firstOrFail();

        $this->assertSame(ApprovalStatus::Draft, $provider->approval_status);
        $this->assertFalse($provider->isPubliclyVisible());
        $this->getJson('/api/v1/providers/'.$provider->slug)->assertNotFound();
    }

    public function test_a_registered_provider_receives_the_provider_role(): void
    {
        $this->postJson('/api/v1/register', $this->payload())->assertCreated();

        $this->assertTrue(User::firstOrFail()->hasRole(UserRole::Provider->value));
    }

    public function test_the_phone_number_is_normalised_to_e164(): void
    {
        $this->postJson('/api/v1/register', $this->payload(['phone' => '57654321']))->assertCreated();

        $this->assertDatabaseHas('users', ['phone' => '+23057654321']);
        $this->assertDatabaseHas('providers', ['phone' => '+23057654321']);
    }

    public function test_whatsapp_defaults_to_the_registered_phone(): void
    {
        $this->postJson('/api/v1/register', $this->payload())->assertCreated();

        $this->assertSame('+23057654321', Provider::firstOrFail()->whatsapp_phone);
    }

    public function test_the_slug_is_unique_across_providers_sharing_a_name(): void
    {
        $this->postJson('/api/v1/register', $this->payload())->assertCreated();
        $this->postJson('/api/v1/register', $this->payload([
            'phone' => '57654322',
            'email' => 'second@example.mu',
        ]))->assertCreated();

        $this->assertSame(2, Provider::whereIn('slug', ['jean-plombier', 'jean-plombier-2'])->count());
    }

    public function test_registration_requires_accepting_the_terms(): void
    {
        $payload = $this->payload();
        unset($payload['accepts_terms']);

        $this->postJson('/api/v1/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('accepts_terms');
    }

    public function test_registration_accepts_no_service_categories(): void
    {
        $this->postJson('/api/v1/register', $this->payload(['service_categories' => []]))
            ->assertCreated();

        $this->assertSame(0, Provider::firstOrFail()->serviceCategories()->count());
    }

    public function test_registration_accepts_omitted_service_categories(): void
    {
        $payload = $this->payload();
        unset($payload['service_categories']);

        $this->postJson('/api/v1/register', $payload)->assertCreated();

        $this->assertSame(0, Provider::firstOrFail()->serviceCategories()->count());
    }

    public function test_registration_requires_a_location(): void
    {
        $payload = $this->payload();
        unset($payload['latitude'], $payload['longitude']);

        $this->postJson('/api/v1/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    #[TestWith(['5765432'])]
    #[TestWith(['77654231'])]
    #[TestWith(['5765 4231'])]
    #[TestWith(['+23057654231'])]
    public function test_registration_rejects_numbers_outside_the_required_mobile_format(string $phone): void
    {
        $this->postJson('/api/v1/register', $this->payload(['phone' => $phone]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_a_phone_number_cannot_be_registered_twice(): void
    {
        $this->postJson('/api/v1/register', $this->payload())->assertCreated();

        $this->postJson('/api/v1/register', $this->payload(['email' => 'other@example.mu']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_an_inactive_category_cannot_be_selected(): void
    {
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $category->update(['is_active' => false]);

        $this->postJson('/api/v1/register', $this->payload(['service_categories' => [$category->id]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('service_categories.0');
    }

    public function test_business_is_not_a_separate_provider_type(): void
    {
        $this->postJson('/api/v1/register', $this->payload(['provider_type' => 'business']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('provider_type');
    }

    #[TestWith(['individual', false])]
    #[TestWith(['agency', true])]
    public function test_a_provider_can_register_without_selecting_a_package(string $providerType, bool $omit): void
    {
        $payload = $this->payload([
            'provider_type' => $providerType,
            'service_categories' => [],
            'subscription_ids' => [],
        ]);
        if ($omit) {
            unset($payload['subscription_ids']);
        }

        $this->postJson('/api/v1/register', $payload)->assertCreated()->assertJsonCount(0, 'data.subscriptions');
        $this->assertDatabaseCount('subscription_user', 0);

        $user = User::firstOrFail();
        $user->markEmailAsVerified();
        $paid = Subscription::query()->where('slug', 'services-plus')->firstOrFail();
        $this->loginAs($user)->postJson('/api/v1/provider/subscriptions', ['subscription_ids' => [$paid->id]])
            ->assertCreated()->assertJsonPath('data.0.membership.state', 'awaiting_approval');
    }

    public function test_an_individual_can_request_all_three_free_subscriptions(): void
    {
        $freeSubscriptions = Subscription::query()->where('tier', 'free')->pluck('id')->all();

        $this->postJson('/api/v1/register', $this->payload(['subscription_ids' => $freeSubscriptions]))
            ->assertCreated()
            ->assertJsonCount(3, 'data.subscriptions');

        $this->assertDatabaseCount('subscription_user', 3);
    }

    public function test_an_individual_can_request_a_paid_subscription(): void
    {
        $paidSubscription = Subscription::query()->where('slug', 'services-plus')->firstOrFail();

        $this->postJson('/api/v1/register', $this->payload(['subscription_ids' => [$paidSubscription->id]]))
            ->assertCreated()
            ->assertJsonPath('data.subscriptions.0.slug', 'services-plus')
            ->assertJsonPath('data.subscriptions.0.membership.state', 'awaiting_approval')
            ->assertJsonPath('data.subscriptions.0.membership.requested_price_rupees', 499);

        $this->assertDatabaseHas('subscription_user', ['subscription_id' => $paidSubscription->id]);
    }

    public function test_an_agency_can_request_one_paid_subscription_from_each_category(): void
    {
        $paidSubscriptions = Subscription::query()
            ->whereIn('slug', ['services-plus', 'rental-pro', 'sales-plus'])
            ->pluck('id')
            ->all();

        $this->postJson('/api/v1/register', $this->payload([
            'provider_type' => 'agency',
            'subscription_ids' => $paidSubscriptions,
        ]))->assertCreated()->assertJsonCount(3, 'data.subscriptions');

        $this->assertDatabaseCount('subscription_user', 3);
    }

    public function test_an_agency_cannot_request_a_free_subscription(): void
    {
        $freeSubscription = Subscription::query()->where('slug', 'services-free')->firstOrFail();

        $this->postJson('/api/v1/register', $this->payload([
            'provider_type' => 'agency',
            'subscription_ids' => [$freeSubscription->id],
        ]))->assertUnprocessable()->assertJsonValidationErrors('subscription_ids');
    }

    public function test_registration_rejects_two_subscriptions_from_the_same_category(): void
    {
        $serviceSubscriptions = Subscription::query()
            ->whereIn('slug', ['services-plus', 'services-pro'])
            ->pluck('id')
            ->all();

        $this->postJson('/api/v1/register', $this->payload([
            'provider_type' => 'agency',
            'subscription_ids' => $serviceSubscriptions,
        ]))->assertUnprocessable()->assertJsonValidationErrors('subscription_ids');
    }

    public function test_approval_fields_cannot_be_set_from_the_registration_payload(): void
    {
        $this->postJson('/api/v1/register', $this->payload([
            'approval_status' => 'approved',
            'is_verified' => true,
            'is_featured' => true,
        ]))->assertCreated();

        $provider = Provider::firstOrFail();

        $this->assertSame(ApprovalStatus::Draft, $provider->approval_status);
        $this->assertFalse($provider->is_verified);
        $this->assertFalse($provider->is_featured);
    }

    private function payload(array $overrides = []): array
    {
        $plumber = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $subscription = Subscription::where('slug', 'services-free')->firstOrFail();

        return array_merge([
            'provider_type' => 'individual',
            'name' => 'Jean Plombier',
            'phone' => '57654321',
            'email' => 'pro@example.mu',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'address' => '10 Royal Road, Port Louis',
            'locality' => 'Port Louis',
            'latitude' => -20.1609,
            'longitude' => 57.5012,
            'service_categories' => [$plumber->id],
            'subscription_ids' => [$subscription->id],
            'accepts_terms' => true,
        ], $overrides);
    }
}

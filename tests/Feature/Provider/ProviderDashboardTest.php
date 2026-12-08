<?php

namespace Tests\Feature\Provider;

use App\Enums\ApprovalStatus;
use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Models\Subscription;
use App\Models\SubscriptionUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\FakeImage;
use Tests\TestCase;

class ProviderDashboardTest extends TestCase
{
    public function test_opening_hours_can_be_saved_and_duplicate_days_are_rejected(): void
    {
        $provider = Provider::factory()->create();
        $hour = ['day_of_week' => 1, 'is_closed' => false, 'opens_at' => '08:00', 'closes_at' => '17:00'];
        $this->loginAs($provider->user);

        $this->putJson('/api/v1/provider/opening-hours', ['hours' => [$hour]])
            ->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('provider_opening_hours', [
            'provider_id' => $provider->id, 'day_of_week' => 1, 'opens_at' => '08:00:00',
        ]);

        $this->putJson('/api/v1/provider/opening-hours', ['hours' => [$hour, $hour]])
            ->assertUnprocessable()->assertJsonValidationErrors('hours.1.day_of_week');
        $this->assertDatabaseCount('provider_opening_hours', 1);
    }

    use RefreshDatabase;

    public function test_a_provider_reads_its_own_profile_with_completeness(): void
    {
        $provider = Provider::factory()->draft()->create();

        $this->loginAs($provider->user)
            ->getJson('/api/v1/provider/profile')
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'draft')
            ->assertJsonStructure(['meta' => ['completeness' => ['percentage', 'missing_required', 'missing_recommended']]]);
    }

    public function test_a_provider_sees_its_exact_address_on_its_own_profile(): void
    {
        $provider = Provider::factory()->draft()->create(['address' => '12 Rue Test']);

        $this->loginAs($provider->user)
            ->getJson('/api/v1/provider/profile')
            ->assertJsonPath('data.address', '12 Rue Test');
    }

    public function test_a_guest_cannot_read_a_provider_dashboard(): void
    {
        $this->getJson('/api/v1/provider/profile')->assertUnauthorized();
    }

    public function test_a_provider_can_edit_its_description(): void
    {
        $provider = Provider::factory()->draft()->create();

        $this->loginAs($provider->user)
            ->putJson('/api/v1/provider/profile', ['description' => 'Twenty years of tiling.'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Twenty years of tiling.');
    }

    public function test_a_provider_cannot_approve_itself_through_the_profile_endpoint(): void
    {
        $provider = Provider::factory()->draft()->create();

        $this->loginAs($provider->user)->putJson('/api/v1/provider/profile', [
            'approval_status' => 'approved',
            'is_verified' => true,
            'is_featured' => true,
        ])->assertOk();

        $provider->refresh();

        $this->assertSame(ApprovalStatus::Draft, $provider->approval_status);
        $this->assertFalse($provider->is_verified);
        $this->assertFalse($provider->is_featured);
    }

    public function test_a_complete_draft_can_be_submitted_for_review(): void
    {
        $provider = $this->completeDraft();

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/profile/submit')
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'pending');

        $this->assertNotNull($provider->refresh()->submitted_at);
    }

    public function test_an_incomplete_draft_cannot_be_submitted(): void
    {
        $provider = Provider::factory()->draft()->create();

        $this->loginAs($provider->user)
            ->postJson('/api/v1/provider/profile/submit')
            ->assertStatus(422);

        $this->assertSame(ApprovalStatus::Draft, $provider->refresh()->approval_status);
    }

    public function test_an_already_approved_provider_cannot_resubmit(): void
    {
        $provider = Provider::factory()->approved()->create();

        $this->loginAs($provider->user)->postJson('/api/v1/provider/profile/submit')->assertForbidden();
    }

    public function test_editing_profile_details_does_not_unpublish_an_approved_provider(): void
    {
        $provider = $this->completeDraft(approved: true);

        $this->loginAs($provider->user)
            ->putJson('/api/v1/provider/profile', ['address' => '99 New Road, Curepipe', 'locality' => 'Curepipe'])
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved');

        $this->getJson('/api/v1/providers/'.$provider->slug)->assertOk()->assertJsonPath('data.locality', 'Curepipe');
        $this->assertDatabaseCount('provider_moderation_events', 0);
    }

    public function test_editing_a_cosmetic_field_leaves_an_approved_provider_public(): void
    {
        $provider = $this->completeDraft(approved: true);

        $this->loginAs($provider->user)
            ->putJson('/api/v1/provider/profile', ['description' => 'Updated blurb.'])
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved');

        $this->getJson('/api/v1/providers/'.$provider->slug)->assertOk();
    }

    public function test_the_migration_restores_automatic_rechecks_and_preserves_first_time_reviews(): void
    {
        $previouslyApproved = Provider::factory()->pending()->create(['is_active' => true]);
        $previouslyApproved->moderationEvents()->create([
            'action' => 'sent_back_to_review',
            'from_status' => 'approved',
            'to_status' => 'pending',
        ]);
        $newProvider = Provider::factory()->pending()->create();

        $migration = require database_path('migrations/2026_12_08_125000_restore_profiles_pending_automatic_rechecks.php');
        $migration->up();

        $this->assertSame(ApprovalStatus::Approved, $previouslyApproved->refresh()->approval_status);
        $this->assertSame(ApprovalStatus::Pending, $newProvider->refresh()->approval_status);
    }

    public function test_a_provider_can_replace_its_service_categories(): void
    {
        $provider = $this->completeDraft();
        $electrician = ServiceCategory::where('slug', 'electrician')->firstOrFail();

        $provider->user->subscriptions()->attach(Subscription::where('slug', 'services-free')->firstOrFail()->id);

        $this->loginAs($provider->user)
            ->putJson('/api/v1/provider/profile', ['service_categories' => [$electrician->id]])
            ->assertOk();

        $this->assertSame([$electrician->id], $provider->serviceCategories()->pluck('service_categories.id')->all());
    }

    #[TestWith(['services-free', 1])]
    #[TestWith(['services-plus', 5])]
    #[TestWith(['services-pro', 5])]
    public function test_service_photo_uploads_use_the_package_limit_for_each_service(string $slug, int $limit): void
    {
        Storage::fake('public');
        $provider = $this->completeDraft(approved: true);
        $membership = SubscriptionUser::create([
            'user_id' => $provider->user_id,
            'subscription_id' => Subscription::where('slug', $slug)->firstOrFail()->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);
        $plumber = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $electrician = ServiceCategory::where('slug', 'electrician')->firstOrFail();
        $provider->serviceCategories()->updateExistingPivot($plumber->id, ['subscription_user_id' => $membership->id]);
        for ($count = 1; $count < $limit; $count++) {
            $provider->portfolioImages()->create([
                'service_category_id' => $plumber->id,
                'path' => 'portfolio/existing-'.$count.'.webp',
                'sort_order' => $count * 10,
            ]);
        }

        $this->loginAs($provider->user)->postJson('/api/v1/provider/portfolio', [
            'image' => FakeImage::upload('job.png', 1200, 800),
            'service_category_id' => $plumber->id,
            'caption' => 'Bathroom refit',
        ])->assertCreated()->assertJsonPath('data.caption', 'Bathroom refit')
            ->assertJsonPath('data.service_category_id', $plumber->id);

        $photo = $provider->portfolioImages()->where('caption', 'Bathroom refit')->firstOrFail();
        $this->assertStringEndsWith('.webp', $photo->path);
        $this->assertSame('image/webp', Storage::disk('public')->mimeType($photo->path));

        $this->postJson('/api/v1/provider/portfolio', [
            'image' => FakeImage::upload('extra.png', 1200, 800),
            'service_category_id' => $plumber->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->getJson('/api/v1/providers/'.$provider->slug)->assertOk()->assertJsonCount($limit, 'data.portfolio_images');

        $this->postJson('/api/v1/provider/portfolio', [
            'image' => FakeImage::upload('electrical.png', 1200, 800),
            'service_category_id' => $electrician->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('service_category_id');

        if ($limit > 1) {
            $provider->serviceCategories()->attach($electrician->id, ['subscription_user_id' => $membership->id]);
            $this->postJson('/api/v1/provider/portfolio', [
                'image' => FakeImage::upload('electrical.png', 1200, 800),
                'service_category_id' => $electrician->id,
            ])->assertCreated();
        }

        $membership->update(['ends_at' => now()->subSecond()]);
        $this->getJson('/api/v1/providers/'.$provider->slug)->assertOk()->assertJsonCount(0, 'data.portfolio_images');
        $this->assertSame($limit, $provider->portfolioImages()->where('service_category_id', $plumber->id)->count());
    }

    public function test_a_non_image_upload_is_rejected(): void
    {
        Storage::fake('public');
        $provider = $this->completeDraft();

        $this->loginAs($provider->user)->postJson('/api/v1/provider/portfolio', [
            'image' => UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('image');
    }

    public function test_a_tiny_image_is_rejected(): void
    {
        Storage::fake('public');
        $provider = $this->completeDraft();

        $this->loginAs($provider->user)->postJson('/api/v1/provider/portfolio', [
            'image' => FakeImage::upload('thumb.png', 50, 50),
        ])->assertStatus(422)->assertJsonValidationErrors('image');
    }

    public function test_a_provider_cannot_delete_another_providers_image(): void
    {
        Storage::fake('public');
        $owner = $this->completeDraft();
        $intruder = Provider::factory()->approved()->create();

        $image = $owner->portfolioImages()->create(['path' => 'demo.jpg', 'sort_order' => 10]);

        $this->loginAs($intruder->user)
            ->deleteJson('/api/v1/provider/portfolio/'.$image->id)
            ->assertForbidden();

        $this->assertDatabaseHas('provider_portfolio_images', ['id' => $image->id]);
    }

    public function test_a_provider_can_reorder_its_portfolio(): void
    {
        $provider = $this->completeDraft();
        $first = $provider->portfolioImages()->create(['path' => 'a.jpg', 'sort_order' => 10]);
        $second = $provider->portfolioImages()->create(['path' => 'b.jpg', 'sort_order' => 20]);

        $this->loginAs($provider->user)
            ->putJson('/api/v1/provider/portfolio/order', ['image_ids' => [$second->id, $first->id]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $second->id);
    }

    private function completeDraft(bool $approved = false): Provider
    {
        $factory = Provider::factory();
        $provider = ($approved ? $factory->approved() : $factory->draft())->create([
            'description' => 'A complete profile.',
            'whatsapp_phone' => '+23057654321',
            'email' => 'complete@example.mu',
        ]);

        $provider->serviceCategories()->attach(ServiceCategory::where('slug', 'plumber')->firstOrFail());

        return $provider;
    }
}

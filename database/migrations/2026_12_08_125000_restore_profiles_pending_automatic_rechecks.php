<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('providers')
            ->where('approval_status', 'pending')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereExists(fn (Builder $events) => $events
                ->selectRaw('1')
                ->from('provider_moderation_events as review')
                ->whereColumn('review.provider_id', 'providers.id')
                ->where('review.action', 'sent_back_to_review')
                ->where('review.from_status', 'approved')
                ->where('review.to_status', 'pending')
                ->whereNotExists(fn (Builder $later) => $later
                    ->selectRaw('1')
                    ->from('provider_moderation_events as later')
                    ->whereColumn('later.provider_id', 'review.provider_id')
                    ->whereColumn('later.id', '>', 'review.id')))
            ->update(['approval_status' => 'approved']);
    }

    public function down(): void
    {
        // Restored profiles may have been moderated since the migration ran.
    }
};

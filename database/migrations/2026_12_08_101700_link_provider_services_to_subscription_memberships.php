<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_service_category', function (Blueprint $table): void {
            $table->foreignId('subscription_user_id')->nullable()->constrained('subscription_user');
        });

        DB::table('provider_service_category')->update([
            'subscription_user_id' => DB::table('subscription_user')
                ->join('subscriptions', 'subscriptions.id', '=', 'subscription_user.subscription_id')
                ->join('providers', 'providers.user_id', '=', 'subscription_user.user_id')
                ->whereColumn('providers.id', 'provider_service_category.provider_id')
                ->where('subscriptions.category', 'services')
                ->orderByRaw('CASE WHEN subscription_user.starts_at <= ? AND subscription_user.ends_at >= ? THEN 0 ELSE 1 END', [now(), now()])
                ->orderByDesc('subscription_user.id')
                ->limit(1)
                ->select('subscription_user.id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('provider_service_category', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subscription_user_id');
        });
    }
};

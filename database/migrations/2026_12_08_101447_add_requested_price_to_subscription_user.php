<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_user', function (Blueprint $table): void {
            $table->unsignedInteger('requested_price_rupees')->nullable();
        });

        DB::table('subscription_user')->update([
            'requested_price_rupees' => DB::table('subscriptions')
                ->select('price_rupees')
                ->whereColumn('subscriptions.id', 'subscription_user.subscription_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('subscription_user', function (Blueprint $table): void {
            $table->dropColumn('requested_price_rupees');
        });
    }
};

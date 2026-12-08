<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscriptions')
            ->where('slug', 'services-free')
            ->update(['photos_per_item_limit' => 1]);

        DB::table('subscriptions')
            ->where('slug', 'services-pro')
            ->update(['active_item_limit' => 10, 'photos_per_item_limit' => 5]);

        DB::table('subscriptions')
            ->where('slug', 'rental-free')
            ->update(['photos_per_item_limit' => 3]);
    }

    public function down(): void
    {
        DB::table('subscriptions')
            ->where('slug', 'services-free')
            ->update(['photos_per_item_limit' => 3]);

        DB::table('subscriptions')
            ->where('slug', 'services-pro')
            ->update(['active_item_limit' => 15, 'photos_per_item_limit' => 10]);

        DB::table('subscriptions')
            ->where('slug', 'rental-free')
            ->update(['photos_per_item_limit' => 5]);
    }
};

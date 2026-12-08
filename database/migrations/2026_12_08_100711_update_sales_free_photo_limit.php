<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscriptions')
            ->where('slug', 'sales-free')
            ->update(['photos_per_item_limit' => 3]);
    }

    public function down(): void
    {
        DB::table('subscriptions')
            ->where('slug', 'sales-free')
            ->update(['photos_per_item_limit' => 5]);
    }
};

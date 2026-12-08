<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_portfolio_images', function (Blueprint $table): void {
            $table->foreignId('service_category_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['provider_id', 'service_category_id']);
        });
    }

    public function down(): void
    {
        Schema::table('provider_portfolio_images', function (Blueprint $table): void {
            $table->dropIndex(['provider_id', 'service_category_id']);
            $table->dropConstrainedForeignId('service_category_id');
        });
    }
};

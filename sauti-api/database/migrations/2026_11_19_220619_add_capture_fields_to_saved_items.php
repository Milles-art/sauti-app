<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            // Machine-readable provenance. Locked down in PRODUCT.md so the
            // publish-with-credit rule can be enforced server-side later.
            $table->string('license', 40)->nullable()->after('source_type');
            $table->text('attribution')->nullable()->after('license');
            $table->timestamp('captured_at')->nullable()->after('fetched_at');
            $table->boolean('provenance_verified')->default(false)->after('captured_at');

            // Per-item capture choice (B6). 'auto' keeps today's behaviour.
            $table->string('quality', 20)->nullable()->default('auto')->after('kind');

            // Source re-check (B7): when the original was last checked and when
            // it was last seen missing. Our copy is kept either way.
            $table->timestamp('last_checked_at')->nullable()->after('captured_at');
            $table->timestamp('source_missing_at')->nullable()->after('last_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            $table->dropColumn([
                'license',
                'attribution',
                'captured_at',
                'provenance_verified',
                'quality',
                'last_checked_at',
                'source_missing_at',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            $table->string('status', 20)->default('ready')->after('source_type');
            $table->string('failure_reason', 255)->nullable()->after('status');
            $table->unsignedInteger('duration_seconds')->nullable()->after('failure_reason');
            $table->timestamp('fetched_at')->nullable()->after('duration_seconds');

            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropColumn(['status', 'failure_reason', 'duration_seconds', 'fetched_at']);
        });
    }
};

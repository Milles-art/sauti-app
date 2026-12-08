<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            // Caption cues with their start second, for search that links to
            // the moment in the material (Phase E2).
            $table->json('transcript_cues')->nullable()->after('transcript_language');
            // A short, local summary of the user's own text, when opted in (E3).
            $table->text('summary')->nullable()->after('transcript_cues');
        });
    }

    public function down(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            $table->dropColumn(['transcript_cues', 'summary']);
        });
    }
};

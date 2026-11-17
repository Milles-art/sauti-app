<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Posts saved from the feed were recorded under the app's earlier name.
     */
    public function up(): void
    {
        DB::table('saved_items')->where('platform', 'Skill-Up')->update(['platform' => 'Madini']);
    }

    public function down(): void
    {
        DB::table('saved_items')->where('platform', 'Madini')->update(['platform' => 'Skill-Up']);
    }
};

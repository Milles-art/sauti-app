<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('publications', 'thumbnail')) {
            Schema::table('publications', function (Blueprint $table) {
                $table->string('thumbnail', 2048)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropColumn('thumbnail');
        });
    }
};

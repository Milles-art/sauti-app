<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communities', function (Blueprint $table) {
            // How a newcomer enters: 'approval' (admin approves a request)
            // or 'invite_only' (an invite equal to the community id is needed).
            $table->string('visibility', 20)->default('approval')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('communities', function (Blueprint $table) {
            $table->dropColumn('visibility');
        });
    }
};

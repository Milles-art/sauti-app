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
        Schema::create('media_objects', function (Blueprint $table) {
            $table->id();
            $table->char('sha256', 64)->unique();
            $table->string('path', 255);
            $table->unsignedBigInteger('bytes');
            $table->string('mime', 60)->default('video/mp4');
            $table->string('state', 20)->default('staged');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'expires_at']);
        });

        Schema::table('saved_items', function (Blueprint $table) {
            $table->foreignId('media_object_id')->nullable()->after('post_id')
                ->constrained('media_objects')->nullOnDelete();
            $table->unsignedBigInteger('size_bytes')->nullable()->after('media_object_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('media_object_id');
            $table->dropColumn('size_bytes');
        });

        Schema::dropIfExists('media_objects');
    }
};

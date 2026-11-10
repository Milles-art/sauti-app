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
        Schema::create('authors', function (Blueprint $table) {
            $table->string('handle')->primary();
            $table->string('name');
            $table->text('bio');
            $table->string('stats')->nullable();
            $table->boolean('verified')->default(false);
            $table->string('avatar')->nullable();
            $table->string('cover')->nullable();
            $table->string('location')->nullable();
            $table->unsignedBigInteger('followers')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('authors');
    }
};

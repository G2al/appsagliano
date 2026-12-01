<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinations', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->string('name', 100);
            $table->string('city', 80);
            $table->string('address', 150);
            $table->boolean('needs_review')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['city', 'address']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinations');
    }
};

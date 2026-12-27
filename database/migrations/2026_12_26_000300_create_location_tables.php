<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->boolean('is_active')->default(true)->index();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('regions')->restrictOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->index(['region_id', 'is_active']);
        });

        Schema::create('wards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->index(['district_id', 'is_active']);
        });

        Schema::create('villages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained('wards')->restrictOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->index(['ward_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('villages');
        Schema::dropIfExists('wards');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('regions');
    }
};

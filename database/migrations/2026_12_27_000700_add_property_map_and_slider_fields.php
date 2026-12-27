<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('nearby');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->boolean('show_in_slider')->default(false)->after('is_listed');
            $table->index(['status', 'is_listed', 'show_in_slider'], 'properties_public_slider_index');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex('properties_public_slider_index');
            $table->dropColumn(['latitude', 'longitude', 'show_in_slider']);
        });
    }
};

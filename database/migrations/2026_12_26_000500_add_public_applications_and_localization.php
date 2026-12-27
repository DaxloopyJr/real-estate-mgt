<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->default('en')->after('profile_photo_path');
            $table->date('date_of_birth')->nullable()->after('locale');
            $table->string('national_id', 100)->nullable()->after('date_of_birth');
            $table->string('address')->nullable()->after('national_id');
            $table->string('city', 100)->nullable()->after('address');
            $table->string('country', 2)->nullable()->after('city');
            $table->string('emergency_contact_name')->nullable()->after('country');
            $table->string('emergency_contact_phone', 50)->nullable()->after('emergency_contact_name');
            $table->string('employer')->nullable()->after('emergency_contact_phone');
            $table->string('occupation')->nullable()->after('employer');
        });

        Schema::table('rental_applications', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('lead_id')->constrained('users')->nullOnDelete();
            $table->date('desired_starts_on')->nullable()->after('documents');
            $table->date('desired_ends_on')->nullable()->after('desired_starts_on');
        });

        Schema::table('website_posts', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('body');
            $table->string('title_sw')->nullable()->after('title');
            $table->text('excerpt_sw')->nullable()->after('excerpt');
            $table->longText('body_sw')->nullable()->after('body');
        });

        Schema::table('website_contents', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('body');
            $table->string('title_sw')->nullable()->after('title');
            $table->text('body_sw')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('rental_applications', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'desired_starts_on', 'desired_ends_on']);
        });

        Schema::table('website_contents', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'title_sw', 'body_sw']);
        });

        Schema::table('website_posts', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'title_sw', 'excerpt_sw', 'body_sw']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'locale', 'date_of_birth', 'national_id', 'address', 'city', 'country',
                'emergency_contact_name', 'emergency_contact_phone', 'employer', 'occupation',
            ]);
        });
    }
};

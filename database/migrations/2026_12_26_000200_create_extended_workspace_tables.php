<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('app_lock_enabled');
            $table->string('profile_photo_path')->nullable()->after('is_active');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('application_name')->nullable()->after('brand_name');
            $table->string('sms_provider')->nullable()->after('website_live');
            $table->string('payment_provider')->nullable()->after('sms_provider');
            $table->string('payment_mode')->default('demo')->after('payment_provider');
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->string('status')->default('active')->after('is_listed');
            $table->string('thumbnail_path')->nullable()->after('photos');
            $table->string('region')->nullable()->after('country');
            $table->string('district')->nullable()->after('region');
            $table->string('ward')->nullable()->after('district');
            $table->string('village')->nullable()->after('ward');
            $table->string('nearby')->nullable()->after('village');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->unsignedTinyInteger('kitchens')->default(0)->after('bedrooms');
            $table->string('rent_type')->default('monthly')->after('status');
            $table->unsignedInteger('rent_duration')->nullable()->after('rent_type');
            $table->string('deposit_type')->default('fixed')->after('deposit');
            $table->string('late_fee_type')->default('percentage')->after('deposit_type');
            $table->decimal('late_fee_amount', 14, 2)->default(0)->after('late_fee_type');
            $table->decimal('incident_receipt_amount', 14, 2)->default(0)->after('late_fee_amount');
            $table->text('notes')->nullable()->after('incident_receipt_amount');
        });

        Schema::create('master_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 60)->index();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('master_data')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['organization_id', 'type']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('maintenance_request_id')->nullable()->after('lease_id')->constrained('maintenance_requests')->nullOnDelete();
            $table->foreignId('maintainer_id')->nullable()->after('maintenance_request_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('rent_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->decimal('current_rent', 14, 2);
            $table->decimal('proposed_rent', 14, 2);
            $table->date('effective_on');
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('utility_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('utility');
            $table->decimal('units_used', 14, 3);
            $table->decimal('rate', 14, 4);
            $table->decimal('amount', 14, 2);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status')->default('draft');
            $table->timestamps();
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bank_reference')->unique();
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->string('status')->default('unmatched');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference')->unique();
            $table->string('subject');
            $table->text('description');
            $table->string('priority')->default('normal');
            $table->string('status')->default('open');
            $table->timestamps();
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('contact_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name');
            $table->string('contact_type')->default('call');
            $table->string('subject');
            $table->text('notes');
            $table->timestamp('follow_up_at')->nullable();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'sender_id', 'recipient_id']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('title');
            $table->text('body');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description');
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('website_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->longText('content');
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
        });

        Schema::create('website_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
        });

        Schema::create('website_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('body')->nullable();
            $table->json('settings')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (array_reverse(['master_data', 'rent_reviews', 'utility_bills', 'bank_transactions', 'support_tickets', 'ticket_messages', 'contact_entries', 'messages', 'reviews', 'activity_logs', 'website_pages', 'website_posts', 'website_contents']) as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['maintenance_request_id']);
            $table->dropForeign(['maintainer_id']);
            $table->dropColumn(['maintenance_request_id', 'maintainer_id']);
        });
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['status', 'thumbnail_path', 'region', 'district', 'ward', 'village', 'nearby']);
        });
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['kitchens', 'rent_type', 'rent_duration', 'deposit_type', 'late_fee_type', 'late_fee_amount', 'incident_receipt_amount', 'notes']);
        });
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['application_name', 'sms_provider', 'payment_provider', 'payment_mode']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'profile_photo_path']);
        });
    }
};

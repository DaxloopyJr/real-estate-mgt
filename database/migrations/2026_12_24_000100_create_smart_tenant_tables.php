<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('brand_name')->default('Property Manager');
            $table->string('primary_color', 7)->default('#0064E6');
            $table->string('currency', 3)->default('USD');
            $table->string('logo_path')->nullable();
            $table->string('ai_provider')->default('fallback');
            $table->text('ai_key')->nullable();
            $table->unsignedInteger('daily_ai_limit')->default(50);
            $table->boolean('website_live')->default(false);
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('permissions')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('custom_role_id')->nullable()->after('organization_id')->constrained('roles')->nullOnDelete();
            $table->string('role')->default('tenant')->after('custom_role_id')->index();
            $table->string('phone')->nullable()->after('email');
            $table->json('notification_preferences')->nullable();
            $table->boolean('app_lock_enabled')->default(false);
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('landlord_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('type')->default('residential');
            $table->text('description')->nullable();
            $table->string('address');
            $table->string('city');
            $table->string('country')->default('US');
            $table->json('photos')->nullable();
            $table->json('amenities')->nullable();
            $table->json('advantages')->nullable();
            $table->string('listing_type')->default('rent');
            $table->boolean('is_listed')->default(true);
            $table->decimal('rent_price', 14, 2)->nullable();
            $table->decimal('sale_price', 14, 2)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('unit_number');
            $table->string('floor')->nullable();
            $table->unsignedTinyInteger('bedrooms')->default(1);
            $table->unsignedTinyInteger('bathrooms')->default(1);
            $table->decimal('rent', 14, 2);
            $table->decimal('deposit', 14, 2)->default(0);
            $table->string('status')->default('vacant')->index();
            $table->json('meter_numbers')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'unit_number']);
        });

        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('landlord_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('rent', 14, 2);
            $table->decimal('deposit', 14, 2)->default(0);
            $table->string('status')->default('active')->index();
            $table->json('renewal_offer')->nullable();
            $table->timestamp('renewal_offered_at')->nullable();
            $table->string('renewal_token', 80)->nullable()->unique();
            $table->boolean('autopay')->default(false);
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('deposit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->decimal('amount', 14, 2);
            $table->text('notes')->nullable();
            $table->date('entry_date');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->string('number')->unique();
            $table->string('type')->default('rent');
            $table->string('description');
            $table->date('issue_date');
            $table->date('due_date')->index();
            $table->decimal('subtotal', 14, 2);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('late_fee', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->string('status')->default('open')->index();
            $table->string('pay_token', 80)->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method');
            $table->string('reference')->nullable();
            $table->string('status')->default('approved');
            $table->string('proof_path')->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->string('vendor');
            $table->decimal('amount', 14, 2);
            $table->date('expense_date');
            $table->text('notes')->nullable();
            $table->string('receipt_path')->nullable();
            $table->timestamps();
        });

        Schema::create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('utility');
            $table->decimal('reading', 14, 3);
            $table->date('reading_date');
            $table->timestamps();
        });

        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('maintainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('priority')->default('normal')->index();
            $table->string('status')->default('open')->index();
            $table->timestamp('preferred_visit_at')->nullable();
            $table->json('photos')->nullable();
            $table->json('proof_photos')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->decimal('labor_hours', 6, 2)->default(0);
            $table->timestamp('on_my_way_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('safe_tips')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('preventive_maintenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedInteger('frequency_days')->default(90);
            $table->date('next_run_on');
            $table->foreignId('maintainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->longText('body');
            $table->string('status')->default('pending');
            $table->string('signer_name')->nullable();
            $table->string('signature_text')->nullable();
            $table->string('signer_ip')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type')->default('move_in');
            $table->timestamp('scheduled_at');
            $table->json('rooms')->nullable();
            $table->string('status')->default('scheduled');
            $table->string('signer_name')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('type')->default('other');
            $table->string('path');
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('capacity')->default(1);
            $table->time('opens_at')->default('06:00');
            $table->time('closes_at')->default('22:00');
            $table->unsignedInteger('slot_minutes')->default(60);
            $table->timestamps();
        });

        Schema::create('facility_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status')->default('confirmed');
            $table->timestamps();
            $table->index(['facility_id', 'starts_at', 'ends_at']);
        });

        Schema::create('visitor_passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->string('visitor_name');
            $table->timestamp('valid_from');
            $table->timestamp('valid_until');
            $table->string('pass_code', 12)->unique();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();
        });

        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('question');
            $table->json('options');
            $table->timestamp('closes_at');
            $table->timestamps();
        });

        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('option_index');
            $table->timestamps();
            $table->unique(['poll_id', 'tenant_id']);
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('new');
            $table->timestamp('follow_up_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->decimal('income', 14, 2)->default(0);
            $table->json('answers')->nullable();
            $table->json('documents')->nullable();
            $table->unsignedInteger('screening_score')->default(0);
            $table->string('status')->default('submitted');
            $table->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('type')->default('system');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('event');
            $table->string('status');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('public_key');
            $table->string('auth_token');
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::create('offline_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_uuid')->unique();
            $table->string('operation');
            $table->json('payload');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Remove user references before dropping organizations and custom roles.
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['organization_id']);
            $table->dropForeign(['custom_role_id']);
        });

        foreach (array_reverse(['organizations', 'roles', 'properties', 'units', 'leases', 'deposit_entries', 'invoices', 'payments', 'expenses', 'meter_readings', 'maintenance_requests', 'preventive_maintenance', 'agreements', 'inspections', 'documents', 'notices', 'facilities', 'facility_bookings', 'visitor_passes', 'polls', 'poll_votes', 'leads', 'rental_applications', 'app_notifications', 'integration_events', 'push_subscriptions', 'offline_operations']) as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['organization_id', 'custom_role_id', 'role', 'phone', 'notification_preferences', 'app_lock_enabled']);
        });
    }
};

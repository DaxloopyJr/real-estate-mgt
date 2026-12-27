<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('region', 100)->nullable()->after('country');
            $table->string('district', 100)->nullable()->after('region');
            $table->string('ward', 100)->nullable()->after('district');
            $table->string('village', 100)->nullable()->after('ward');
            $table->string('specialization', 140)->nullable()->after('occupation');
            $table->unsignedTinyInteger('years_experience')->nullable()->after('specialization');
            $table->json('kyc_documents')->nullable()->after('years_experience');
        });

        Schema::table('agreements', function (Blueprint $table) {
            $table->foreignId('content_updated_by')->nullable()->after('body')->constrained('users')->nullOnDelete();
            $table->timestamp('content_updated_at')->nullable()->after('content_updated_by');
            $table->foreignId('owner_signed_by')->nullable()->after('signer_ip')->constrained('users')->nullOnDelete();
            $table->string('owner_signer_name')->nullable()->after('owner_signed_by');
            $table->string('owner_signature_text')->nullable()->after('owner_signer_name');
            $table->string('owner_signer_ip', 45)->nullable()->after('owner_signature_text');
            $table->timestamp('owner_signed_at')->nullable()->after('owner_signer_ip');
        });
    }

    public function down(): void
    {
        Schema::table('agreements', function (Blueprint $table) {
            $table->dropForeign(['content_updated_by']);
            $table->dropForeign(['owner_signed_by']);
            $table->dropColumn([
                'content_updated_by', 'content_updated_at', 'owner_signed_by', 'owner_signer_name',
                'owner_signature_text', 'owner_signer_ip', 'owner_signed_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'region', 'district', 'ward', 'village', 'specialization', 'years_experience', 'kyc_documents',
            ]);
        });
    }
};

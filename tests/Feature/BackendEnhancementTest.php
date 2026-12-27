<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackendEnhancementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_home_handles_a_property_without_gallery_and_login_links_home(): void
    {
        $property = Property::where('is_listed', true)->firstOrFail();
        $property->update(['thumbnail_path' => null, 'photos' => []]);

        $this->get('/')->assertOk()->assertSee($property->name);
        $this->get('/login')->assertOk()
            ->assertSee('bi-house-door', false)
            ->assertSee('href="'.route('home').'"', false);
    }

    public function test_organization_currency_applies_to_workspace_pdfs_and_public_pages(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $organization = $owner->organization;
        $organization->update(['currency' => 'TZS']);
        $invoice = Invoice::firstOrFail();
        $agreement = Agreement::firstOrFail();

        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('TSh');
        $this->actingAs($owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('TSh');
        $this->actingAs($owner)->get(route('agreements.show', $agreement))->assertOk()->assertSee('TSh');
        $this->get(route('pay.public', $invoice->pay_token))->assertOk()->assertSee('TSh');

        $organization->update(['currency' => 'EUR']);
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('€');
    }

    public function test_maintainer_profile_photo_personal_details_and_private_kyc_are_managed_securely(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $owner = User::where('role', 'owner')->firstOrFail();

        $this->actingAs($owner)->post(route('maintainers.store'), [
            'name' => 'Neema Technician', 'email' => 'neema.tech@example.test',
            'phone' => '+255700000010', 'password' => 'secure-pass123',
            'date_of_birth' => '1994-04-12', 'national_id' => 'NIDA-MAINT-01',
            'address' => '15 Sokoine Road', 'city' => 'Arusha', 'country' => 'tz',
            'region' => 'Arusha', 'district' => 'Arusha City', 'ward' => 'Kaloleni', 'village' => 'Central',
            'emergency_contact_name' => 'Neema Contact', 'emergency_contact_phone' => '+255700000011',
            'specialization' => 'Electrical', 'years_experience' => 7,
            'profile_photo' => UploadedFile::fake()->image('maintainer.png', 240, 240),
            'identity_document' => UploadedFile::fake()->create('identity.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $maintainer = User::where('email', 'neema.tech@example.test')->firstOrFail();
        $this->assertSame('NIDA-MAINT-01', $maintainer->national_id);
        $this->assertSame('Arusha City', $maintainer->district);
        Storage::disk('local')->assertExists($maintainer->profile_photo_path);
        Storage::disk('local')->assertExists($maintainer->kyc_documents[0]['path']);

        $this->actingAs($owner)->get('/maintainers')->assertOk()
            ->assertSee('View details')->assertSee('Neema Technician')
            ->assertDontSee('NIDA-MAINT-01');
        $this->actingAs($owner)->get(route('maintainers.photo', $maintainer))->assertOk();
        $this->actingAs($owner)->get(route('maintainers.documents.download', [$maintainer, 0]))->assertOk();

        $this->actingAs($owner)->patch(route('maintainers.update', $maintainer), [
            'name' => 'Neema Technician', 'email' => $maintainer->email,
            'country' => 'TZ', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('NIDA-MAINT-01', $maintainer->fresh()->national_id);

        $otherOrganization = Organization::create(['name' => 'Other Org', 'slug' => 'other-org', 'brand_name' => 'Other Org']);
        $otherOwner = User::create(['organization_id' => $otherOrganization->id, 'name' => 'Other Owner', 'email' => 'other.owner@example.test', 'role' => 'owner', 'password' => 'password']);
        $this->actingAs($otherOwner)->get(route('maintainers.documents.download', [$maintainer, 0]))->assertNotFound();
        $this->get('/media/'.$maintainer->profile_photo_path)->assertNotFound();
        $this->get('/media/'.$maintainer->kyc_documents[0]['path'])->assertNotFound();
    }

    public function test_swahili_is_complete_and_renders_across_backend_modules(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $translations = json_decode(file_get_contents(base_path('lang/sw.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Kituo cha makusanyo', $translations['Collections desk']);
        $this->assertSame('Maudhui ya mkataba hufungwa baada ya upande wowote kusaini.', $translations['Agreement content is locked after either party signs.']);

        $pages = [
            '/dashboard' => 'Mkusanyiko wa mali',
            '/properties' => 'Kuongeza mali',
            '/units' => 'Vyumba',
            '/tenants' => 'Wapangaji',
            '/applications' => 'Watajwa na maombi',
            '/agreements' => 'Makubaliano',
            '/collections' => 'Kila kiasi kisicholipwa, mahali pamoja.',
            '/invoices' => 'Ankara',
            '/utilities' => 'Malipo ya huduma',
            '/expenses' => 'Matumizi',
            '/bank-reconciliation' => 'Upatanisho wa benki',
            '/repairs' => 'Matengenezo',
            '/maintainers' => 'Mafundi',
            '/calendar' => 'Kalenda',
            '/messages' => 'Ujumbe',
            '/notices' => 'Taarifa',
            '/reports' => 'Ripoti',
            '/admin/website' => 'Maudhui ya tovuti',
            '/settings' => 'Mipangilio',
        ];

        foreach ($pages as $path => $expected) {
            $this->actingAs($owner)->withSession(['locale' => 'sw'])
                ->get($path)->assertOk()->assertSee($expected);
        }
    }

    public function test_owner_edits_agreement_before_signing_and_both_signatures_unlock_pdf(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $agreement = Agreement::firstOrFail();

        $this->actingAs($owner)->patch(route('agreements.update', $agreement), [
            'title' => 'Updated residential lease',
            'body' => 'Updated agreement terms approved for owner and tenant review before either signature.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Updated residential lease', $agreement->fresh()->title);
        $this->assertSame($owner->id, $agreement->fresh()->content_updated_by);

        $this->actingAs($owner)->post(route('agreements.owner-sign', $agreement), [
            'signer_name' => $owner->name, 'consent' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('owner_signed', $agreement->fresh()->status);
        $this->actingAs($owner)->patch(route('agreements.update', $agreement), [
            'title' => 'Too late', 'body' => 'This content must not be changed after a signature.',
        ])->assertStatus(422);
        $this->actingAs($tenant)->get(route('agreements.pdf', $agreement))->assertNotFound();

        $this->actingAs($tenant)->post(route('agreements.sign', $agreement), [
            'signer_name' => $tenant->name, 'consent' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('signed', $agreement->fresh()->status);
        $this->assertNotNull($agreement->lease->fresh()->signed_at);
        $this->actingAs($tenant)->get(route('agreements.pdf', $agreement))->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}

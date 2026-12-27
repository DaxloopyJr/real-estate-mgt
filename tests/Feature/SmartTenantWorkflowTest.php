<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\RentalApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SmartTenantWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_every_demo_role_can_open_its_dashboard(): void
    {
        foreach (['owner', 'tenant', 'maintainer', 'landlord', 'staff', 'super_admin'] as $role) {
            $user = User::where('role', $role)->firstOrFail();
            $this->actingAs($user)->get('/dashboard')->assertOk();
        }
    }

    public function test_tenant_payment_updates_balance_and_creates_payment(): void
    {
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $invoice = Invoice::where('status', 'open')->firstOrFail();
        $response = $this->actingAs($tenant)->post(route('invoices.pay', $invoice), [
            'method' => 'demo', 'amount' => 100,
        ]);
        $response->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertEquals(100, $invoice->amount_paid);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'amount' => 100]);
    }

    public function test_role_permissions_and_record_scoping_are_enforced(): void
    {
        $maintainer = User::where('role', 'maintainer')->firstOrFail();
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $this->actingAs($maintainer)->get('/collections')->assertForbidden();
        $this->actingAs($tenant)->get('/settings')->assertForbidden();

        $otherTenant = User::create([
            'organization_id' => $tenant->organization_id,
            'name' => 'Other Tenant', 'email' => 'other@example.com', 'password' => 'secret-password', 'role' => 'tenant',
        ]);
        $invoice = Invoice::firstOrFail();
        $invoice->update(['tenant_id' => $otherTenant->id]);
        $this->actingAs($tenant)->get(route('invoices.show', $invoice))->assertNotFound();
    }

    public function test_facility_cannot_be_overbooked_beyond_capacity(): void
    {
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $facility = Facility::firstOrFail();
        $facility->update(['capacity' => 1]);
        $existing = FacilityBooking::where('facility_id', $facility->id)->firstOrFail();
        $response = $this->actingAs($tenant)->post('/community/bookings', [
            'facility_id' => $facility->id,
            'starts_at' => $existing->starts_at->toDateTimeString(),
            'ends_at' => $existing->ends_at->toDateTimeString(),
        ]);
        $response->assertSessionHasErrors('starts_at');
        $this->assertSame(1, FacilityBooking::where('facility_id', $facility->id)->count());
    }

    public function test_maintainer_must_supply_proof_before_completing_job(): void
    {
        Storage::fake('public');
        $maintainer = User::where('role', 'maintainer')->firstOrFail();
        $job = MaintenanceRequest::whereNotNull('maintainer_id')->whereNot('status', 'completed')->firstOrFail();
        $this->actingAs($maintainer)->patch(route('repairs.update', $job), [
            'status' => 'completed', 'priority' => $job->priority,
        ])->assertSessionHasErrors('proof_photos');

        $this->actingAs($maintainer)->patch(route('repairs.update', $job), [
            'status' => 'completed', 'priority' => $job->priority,
            'proof_photos' => [UploadedFile::fake()->image('after.jpg')],
        ])->assertSessionHasNoErrors();
        $this->assertSame('completed', $job->fresh()->status);
        $this->assertNotEmpty($job->fresh()->proof_photos);
    }

    public function test_public_renewal_link_accepts_offer_once(): void
    {
        $lease = \App\Models\Lease::firstOrFail();
        $originalEnd = $lease->ends_on->copy();
        $response = $this->post(route('lease.offer.respond', $lease->renewal_token), ['decision' => 'accepted']);
        $response->assertSessionHasNoErrors();
        $lease->refresh();
        $this->assertSame('accepted', $lease->renewal_offer['status']);
        $this->assertSame($originalEnd->addMonths(12)->toDateString(), $lease->ends_on->toDateString());
        $this->post(route('lease.offer.respond', $lease->renewal_token), ['decision' => 'accepted'])->assertStatus(422);
    }

    public function test_application_approval_creates_tenant_lease_and_agreement(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $application = RentalApplication::firstOrFail();
        $this->actingAs($owner)->post(route('applications.approve', $application))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $application->email, 'role' => 'tenant']);
        $this->assertDatabaseHas('leases', ['unit_id' => $application->unit_id, 'status' => 'active']);
        $this->assertSame('approved', $application->fresh()->status);
        $this->assertSame('occupied', $application->unit->fresh()->status);
    }

    public function test_primary_pages_render_without_server_errors(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $invoice = Invoice::firstOrFail();
        $repair = MaintenanceRequest::firstOrFail();
        $agreement = \App\Models\Agreement::firstOrFail();
        foreach (['/properties', '/invoices', '/invoices/'.$invoice->id, '/leases', '/inspections', '/repairs', '/repairs/'.$repair->id, '/applications', '/expenses', '/community', '/documents', '/reports', '/settings', '/collections', '/agreements/'.$agreement->id, '/notifications'] as $path) {
            $bufferLevel = ob_get_level();
            $response = $this->actingAs($owner)->get($path);
            $this->assertSame(200, $response->status(), 'Owner page failed: '.$path);
            $this->assertSame($bufferLevel, ob_get_level(), 'Owner page left an output buffer open: '.$path);
        }
        $tenant = User::where('role', 'tenant')->firstOrFail();
        foreach (['/invoices', '/leases', '/inspections', '/repairs', '/repairs/create', '/community', '/documents', '/assistant', '/agreements/'.$agreement->id] as $path) {
            $bufferLevel = ob_get_level();
            $this->actingAs($tenant)->get($path)->assertOk();
            $this->assertSame($bufferLevel, ob_get_level(), 'Tenant page left an output buffer open: '.$path);
        }
    }

    public function test_pdf_receipt_and_signed_agreement_download(): void
    {
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $paidInvoice = Invoice::where('status', 'paid')->firstOrFail();
        $this->actingAs($tenant)->get(route('invoices.receipt', $paidInvoice))->assertOk()->assertHeader('content-type', 'application/pdf');

        $agreement = \App\Models\Agreement::firstOrFail();
        $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($owner)->post(route('agreements.owner-sign', $agreement), [
            'signer_name' => $owner->name, 'consent' => '1',
        ]);
        $this->actingAs($tenant)->post(route('agreements.sign', $agreement), [
            'signer_name' => $tenant->name, 'consent' => '1',
        ]);
        $this->actingAs($tenant)->get(route('agreements.pdf', $agreement))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_tenant_assistant_uses_real_invoice_balance(): void
    {
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $response = $this->actingAs($tenant)->postJson('/assistant', ['message' => 'What is my balance?']);
        $response->assertOk()->assertJsonPath('mode', 'local');
        $this->assertStringContainsString('INV-', $response->json('answer'));
    }

    public function test_landlord_cannot_remind_for_another_landlords_lease_or_open_community(): void
    {
        $landlord = User::where('role', 'landlord')->firstOrFail();
        $owner = User::where('role', 'owner')->firstOrFail();
        $invoice = Invoice::where('status', 'open')->firstOrFail();
        $invoice->lease()->update(['landlord_id' => $owner->id]);

        $this->actingAs($landlord)->post(route('collections.remind', $invoice))->assertNotFound();
        $this->assertNull($invoice->fresh()->last_reminded_at);
        $this->actingAs($landlord)->get('/community')->assertForbidden();
    }

    public function test_manager_can_unassign_a_maintainer(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $job = MaintenanceRequest::whereNotNull('maintainer_id')->where('status', 'assigned')->firstOrFail();

        $this->actingAs($owner)->patch(route('repairs.update', $job), [
            'maintainer_id' => null,
            'status' => 'open',
            'priority' => $job->priority,
        ])->assertSessionHasNoErrors();

        $this->assertNull($job->fresh()->maintainer_id);
        $this->assertSame('open', $job->fresh()->status);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\RentReview;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\Unit;
use App\Models\User;
use App\Models\UtilityBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExtendedWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_all_expanded_owner_pages_and_reports_render(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $paths = ['/units', '/tenants', '/agreements', '/lease-offers', '/rent-reviews', '/invoices/create', '/utilities', '/bank-reconciliation', '/maintainers', '/calendar', '/messages', '/contact-diary', '/notices', '/support', '/reviews', '/admin/master-data', '/admin/users', '/admin/activity', '/admin/website'];
        foreach ($paths as $path) $this->actingAs($owner)->get($path)->assertOk();
        foreach (['income', 'expenses', 'profit-loss', 'expense-category', 'ledger', 'deposits', 'arrears', 'property-performance', 'rent-roll', 'property-units', 'vacancy', 'lease-expiry', 'tenant-history', 'leads-applications', 'maintenance', 'maintainer-performance'] as $report) {
            $this->actingAs($owner)->get('/reports/'.$report)->assertOk();
            $this->actingAs($owner)->get('/reports/export/'.$report)->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_owner_can_create_an_invoice_for_an_active_lease(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail(); $lease = Lease::where('status', 'active')->firstOrFail();
        $this->actingAs($owner)->post('/invoices', ['lease_id' => $lease->id, 'type' => 'other', 'description' => 'Key replacement', 'issue_date' => today()->toDateString(), 'due_date' => today()->addWeek()->toDateString(), 'subtotal' => 45, 'tax' => 5, 'late_fee' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['lease_id' => $lease->id, 'description' => 'Key replacement', 'total' => 50]);
    }

    public function test_utility_draft_generates_one_tenant_invoice(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail(); $unit = Unit::whereHas('activeLease')->firstOrFail();
        $this->actingAs($owner)->post('/utilities', ['unit_id' => $unit->id, 'utility' => 'electricity', 'units_used' => 20, 'rate' => 1.25, 'period_start' => today()->subMonth()->toDateString(), 'period_end' => today()->toDateString()])->assertSessionHasNoErrors();
        $bill = UtilityBill::where('utility', 'electricity')->firstOrFail(); $this->assertEquals(25, $bill->amount);
        $this->actingAs($owner)->post(route('utilities.invoice', $bill))->assertSessionHasNoErrors();
        $this->assertNotNull($bill->fresh()->invoice_id); $this->assertDatabaseHas('invoices', ['id' => $bill->fresh()->invoice_id, 'type' => 'utility', 'total' => 25]);
        $this->actingAs($owner)->post(route('utilities.invoice', $bill))->assertStatus(422);
    }

    public function test_bank_transaction_reconciles_equal_unmatched_payment(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail(); $invoice = Invoice::firstOrFail();
        $payment = Payment::create(['organization_id' => $owner->organization_id, 'invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id, 'amount' => 75, 'method' => 'bank_transfer', 'reference' => 'TEST-BANK-75', 'status' => 'approved', 'paid_at' => now()]);
        $this->actingAs($owner)->post('/bank-reconciliation', ['bank_reference' => 'TEST-BANK-75', 'transaction_date' => today()->toDateString(), 'amount' => 75, 'notes' => 'Test statement line'])->assertSessionHasNoErrors();
        $transaction = \App\Models\BankTransaction::where('bank_reference', 'TEST-BANK-75')->firstOrFail();
        $this->actingAs($owner)->post(route('banking.reconcile', $transaction), ['payment_id' => $payment->id])->assertSessionHasNoErrors();
        $this->assertSame('reconciled', $transaction->fresh()->status); $this->assertSame($payment->id, $transaction->fresh()->payment_id);
    }

    public function test_tenant_support_review_and_message_workflows(): void
    {
        $tenant = User::where('role', 'tenant')->firstOrFail(); $staff = User::where('role', 'staff')->firstOrFail(); $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($tenant)->post('/support', ['subject' => 'Portal help', 'description' => 'Please help with my document upload.', 'priority' => 'normal'])->assertSessionHasNoErrors();
        $ticket = SupportTicket::where('subject', 'Portal help')->firstOrFail();
        $this->actingAs($tenant)->post(route('support.reply', $ticket), ['body' => 'This is the exact document name.'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch(route('support.update', $ticket), ['status' => 'resolved', 'assigned_to' => $owner->id])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->actingAs($tenant)->post('/messages', ['recipient_id' => $staff->id, 'body' => 'Thank you for your help.'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get('/messages?contact='.$tenant->id)->assertOk()->assertSee('Thank you for your help.');
        $this->actingAs($tenant)->post('/reviews', ['rating' => 4, 'title' => 'Good communication', 'body' => 'The team kept me informed throughout the repair.'])->assertSessionHasNoErrors();
        $review = Review::where('title', 'Good communication')->firstOrFail(); $this->assertSame('pending', $review->status);
        $this->actingAs($owner)->patch(route('reviews.update', $review), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $review->fresh()->status);
    }

    public function test_master_data_roles_and_user_administration(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($owner)->post('/admin/master-data', ['type' => 'amenity', 'name' => 'Rooftop terrace', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('master_data', ['name' => 'Rooftop terrace', 'type' => 'amenity']);
        $this->actingAs($owner)->post('/admin/roles', ['name' => 'Finance viewer', 'permissions' => ['finance', 'reports']])->assertSessionHasNoErrors();
        $role = \App\Models\Role::where('name', 'Finance viewer')->firstOrFail();
        $this->actingAs($owner)->post('/admin/users', ['name' => 'Finance Staff', 'email' => 'finance@example.com', 'role' => 'staff', 'custom_role_id' => $role->id, 'password' => 'secret-password'])->assertSessionHasNoErrors();
        $account = User::where('email', 'finance@example.com')->firstOrFail(); $this->assertTrue($account->fresh()->hasPermission('finance')); $this->assertFalse($account->fresh()->hasPermission('administration'));
        $this->actingAs($account)->get('/reports')->assertOk(); $this->actingAs($account)->get('/admin/users')->assertForbidden();
        $this->actingAs($owner)->patch(route('admin.users.update', $account), ['name' => 'Finance Staff', 'role' => 'staff', 'custom_role_id' => $role->id, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($account->fresh()->is_active);
        $this->postJson('/api/v1/login', ['email' => 'finance@example.com', 'password' => 'secret-password'])->assertForbidden();
    }

    public function test_daily_automation_applies_due_approved_rent_review_once_effective(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail(); $lease = Lease::where('status', 'active')->firstOrFail();
        $review = RentReview::create(['organization_id' => $owner->organization_id, 'lease_id' => $lease->id, 'current_rent' => $lease->rent, 'proposed_rent' => 1400, 'effective_on' => today()->addDay(), 'status' => 'approved', 'reviewed_by' => $owner->id]);
        $this->artisan('smarttenant:daily')->assertSuccessful(); $this->assertNotEquals(1400, (float) $lease->fresh()->rent);
        $this->travel(1)->day(); $this->artisan('smarttenant:daily')->assertSuccessful();
        $this->assertEquals(1400, (float) $lease->fresh()->rent); $this->assertSame('approved', $review->fresh()->status);
    }
}

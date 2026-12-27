<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AppNotification;
use App\Models\Expense;
use App\Models\IntegrationEvent;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RentalApplication;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function collections(): View
    {
        $query = Invoice::with('tenant', 'lease.unit.property')->where('status', '!=', 'paid')->orderBy('due_date');
        Auth::user()->role === 'landlord'
            ? $query->whereHas('lease', fn ($q) => $q->where('landlord_id', Auth::id()))
            : $query->where('organization_id', $this->organizationId());

        return view('collections.index', ['invoices' => $query->get()]);
    }

    public function remind(Invoice $invoice): RedirectResponse
    {
        abort_unless(Auth::user()->isManager() || Auth::user()->role === 'landlord', 403);
        abort_unless($invoice->organization_id === $this->organizationId(), 404);
        if (Auth::user()->role === 'landlord') {
            abort_unless($invoice->lease()->where('landlord_id', Auth::id())->exists(), 404);
        }
        $invoice->load('tenant', 'lease.unit.property');
        $balance = number_format($invoice->balance(), 2);
        $body = 'Hello '.$invoice->tenant->name.', your invoice '.$invoice->number.' has an outstanding balance of '.$balance.'. View your secure pay link: '.route('pay.public', $invoice->pay_token);
        Mail::raw($body, function ($message) use ($invoice) {
            $message->to($invoice->tenant->email)->subject('Payment reminder — '.$invoice->number);
        });
        $invoice->update(['last_reminded_at' => now()]);
        AppNotification::create([
            'organization_id' => $invoice->organization_id,
            'user_id' => $invoice->tenant_id,
            'title' => __('Payment reminder'),
            'body' => $invoice->number.' has an outstanding balance of '.$balance.'.',
            'type' => 'collections',
        ]);
        IntegrationEvent::create([
            'organization_id' => $invoice->organization_id,
            'provider' => 'email',
            'event' => 'payment_reminder',
            'status' => 'queued',
            'payload' => ['invoice_id' => $invoice->id],
        ]);

        return back()->with('success', __('Reminder queued by email and delivered in-app.'));
    }

    public function expenses(): View
    {
        return view('expenses.index', [
            'expenses' => Expense::with('property')->where('organization_id', $this->organizationId())->latest('expense_date')->paginate(15),
            'properties' => Property::where('organization_id', $this->organizationId())->get(),
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->isManager(), 403);
        $data = $request->validate([
            'property_id' => ['nullable', 'exists:properties,id'],
            'category' => ['required', 'string', 'max:80'],
            'vendor' => ['required', 'string', 'max:140'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'receipt' => ['nullable', 'file', 'max:8192', 'mimes:pdf,jpg,jpeg,png'],
        ]);
        if (! empty($data['property_id'])) {
            abort_unless(Property::whereKey($data['property_id'])->where('organization_id', $this->organizationId())->exists(), 422);
        }
        $data['organization_id'] = $this->organizationId();
        $data['user_id'] = Auth::id();
        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = $request->file('receipt')->store('receipts/'.$this->organizationId(), 'public');
        }
        Expense::create($data);

        return back()->with('success', __('Expense recorded.'));
    }

    public function applications(): View
    {
        return view('applications.index', [
            'applications' => RentalApplication::with('property', 'unit', 'user')->where('organization_id', $this->organizationId())->latest()->get(),
            'leads' => Lead::with('property')->where('organization_id', $this->organizationId())->latest()->limit(12)->get(),
        ]);
    }

    public function approveApplication(RentalApplication $application): RedirectResponse
    {
        $this->authorizeOrganization($application);
        abort_unless(Auth::user()->isManager(), 403);
        abort_if($application->status === 'approved', 422, __('This application is already approved.'));
        abort_unless($application->unit_id, 422, __('Assign an available unit before approval.'));
        $application->load('user', 'property');
        abort_if(! $application->user && User::where('email', $application->email)->exists(), 422, __('A user with this email already exists.'));
        if ($application->user) {
            abort_unless($application->user->role === 'tenant' && (int) $application->user->organization_id === (int) $application->organization_id, 422);
        }

        $start = ($application->desired_starts_on?->copy() ?? now()->addDays(7))->startOfDay();
        $end = ($application->desired_ends_on?->copy() ?? $start->copy()->addYear())->startOfDay();
        abort_if($end->lte($start), 422, __('The requested lease end date must be after the start date.'));
        $createdAccount = false;

        DB::transaction(function () use ($application, $start, $end, &$createdAccount) {
            $unit = Unit::whereKey($application->unit_id)->lockForUpdate()->firstOrFail();
            $unit->load('leases');
            abort_unless($unit->isAvailableFor($start, $end), 422, __('This unit is no longer available for the requested dates.'));

            $tenant = $application->user;
            if (! $tenant) {
                $createdAccount = true;
                $tenant = User::create([
                    'organization_id' => $this->organizationId(), 'name' => $application->name,
                    'email' => $application->email, 'phone' => $application->phone,
                    'role' => 'tenant', 'password' => Str::random(32),
                ]);
                $application->user()->associate($tenant);
            }

            $lease = Lease::create([
                'organization_id' => $this->organizationId(), 'unit_id' => $unit->id, 'tenant_id' => $tenant->id,
                'landlord_id' => $application->property?->landlord_id, 'starts_on' => $start, 'ends_on' => $end,
                'rent' => $unit->rent, 'deposit' => $unit->deposit, 'status' => 'active', 'renewal_token' => Str::random(64),
            ]);
            Agreement::create([
                'organization_id' => $this->organizationId(), 'lease_id' => $lease->id,
                'title' => __('Residential Lease — ').$application->property->name.' '.$unit->unit_number,
                'body' => __('This lease records the agreed tenancy, rent, deposit, resident responsibilities, property care standards, and applicable local housing protections.'),
            ]);
            $unit->update(['status' => 'occupied']);
            $application->update(['status' => 'approved']);
            $application->lead?->update(['status' => 'closed']);
            if ($createdAccount) Password::sendResetLink(['email' => $tenant->email]);
        });

        return back()->with('success', $createdAccount
            ? 'Tenant, active lease, and agreement created. Account setup email queued.'
            : 'The registered tenant, requested lease dates, and agreement are now approved.');
    }

    public function updateLead(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeOrganization($lead);
        $data = $request->validate(['status' => ['required', 'in:new,contacted,viewing_booked,application,closed,expired']]);
        $lead->update($data);

        return back()->with('success', __('Lead stage updated.'));
    }

    public function reports(): View
    {
        $orgId = $this->organizationId();
        $income = Payment::where('organization_id', $orgId)->sum('amount');
        $expenses = Expense::where('organization_id', $orgId)->sum('amount');
        $unpaid = Invoice::with('tenant', 'lease.unit')->where('organization_id', $orgId)->where('status', '!=', 'paid')->get();

        return view('reports.index', [
            'income' => $income,
            'expenses' => $expenses,
            'profit' => $income - $expenses,
            'unpaid' => $unpaid,
            'aging' => [
                'Current' => $unpaid->where('due_date', '>=', today())->sum(fn ($i) => $i->balance()),
                '1–30 days' => $unpaid->filter(fn ($i) => $i->due_date->diffInDays(today()) <= 30 && $i->due_date->isPast())->sum(fn ($i) => $i->balance()),
                '31–60 days' => $unpaid->filter(fn ($i) => $i->due_date->diffInDays(today()) > 30 && $i->due_date->diffInDays(today()) <= 60)->sum(fn ($i) => $i->balance()),
                '60+ days' => $unpaid->filter(fn ($i) => $i->due_date->diffInDays(today()) > 60)->sum(fn ($i) => $i->balance()),
            ],
            'rentRoll' => Lease::with('unit.property', 'tenant')->where('organization_id', $orgId)->where('status', 'active')->get(),
        ]);
    }

    public function export(string $report)
    {
        abort_unless(in_array($report, ['income', 'expenses', 'arrears', 'rent-roll'], true), 404);
        $rows = match ($report) {
            'income' => Payment::with('invoice')->where('organization_id', $this->organizationId())->get()->map(fn ($p) => [$p->paid_at, $p->invoice->number, $p->method, $p->reference, $p->amount]),
            'expenses' => Expense::with('property')->where('organization_id', $this->organizationId())->get()->map(fn ($e) => [$e->expense_date, $e->property?->name, $e->category, $e->vendor, $e->amount]),
            'arrears' => Invoice::with('tenant', 'lease.unit')->where('organization_id', $this->organizationId())->where('status', '!=', 'paid')->get()->map(fn ($i) => [$i->number, $i->tenant->name, $i->lease->unit->unit_number, $i->due_date, $i->balance()]),
            'rent-roll' => Lease::with('tenant', 'unit.property')->where('organization_id', $this->organizationId())->where('status', 'active')->get()->map(fn ($l) => [$l->unit->property->name, $l->unit->unit_number, $l->tenant->name, $l->starts_on, $l->ends_on, $l->rent]),
        };

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($value) => (string) $value, $row));
            }
            fclose($out);
        }, $report.'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    public function settings(): View
    {
        return view('settings.index', ['organization' => $this->organization()]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('administration'), 403);
        $data = $request->validate([
            'application_name' => ['nullable', 'string', 'max:100'],
            'brand_name' => ['required', 'string', 'max:100'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'currency' => ['required', 'string', 'size:3', 'in:'.implode(',', array_keys(\App\Support\Currency::choices()))],
            'ai_provider' => ['required', 'in:fallback,openai,anthropic,gemini'],
            'ai_key' => ['nullable', 'string', 'max:500'],
            'website_live' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'max:4096'],
            'brand_tagline' => ['nullable', 'string', 'max:140'],
            'brand_tagline_sw' => ['nullable', 'string', 'max:140'],
            'footer_text' => ['nullable', 'string', 'max:600'],
            'footer_text_sw' => ['nullable', 'string', 'max:600'],
            'footer_credit' => ['nullable', 'string', 'max:180'],
            'footer_credit_sw' => ['nullable', 'string', 'max:180'],
            'footer_links' => ['nullable', 'string', 'max:2000'],
            'sms_provider' => ['nullable', 'in:twilio,africas_talking,other'],
            'sms_sender' => ['nullable', 'string', 'max:80'],
            'email_from' => ['nullable', 'email'],
            'payment_provider' => ['nullable', 'in:stripe,razorpay,bank,other'],
            'payment_mode' => ['required', 'in:demo,bank_transfer,live'],
        ]);
        $org = $this->organization();
        if (! empty($data['ai_key'])) {
            $data['ai_key'] = Crypt::encryptString($data['ai_key']);
        } else {
            unset($data['ai_key']);
        }
        $data['website_live'] = $request->boolean('website_live');
        $settings = $org->settings ?? [];
        $settings['sms_sender'] = $data['sms_sender'] ?? null;
        $settings['email_from'] = $data['email_from'] ?? null;
        foreach (['brand_tagline', 'brand_tagline_sw', 'footer_text', 'footer_text_sw', 'footer_credit', 'footer_credit_sw'] as $field) {
            $settings[$field] = $data[$field] ?? null;
        }
        $settings['footer_links'] = $this->parseFooterLinks(\App\Support\RichText::plain($data['footer_links'] ?? ''));
        unset(
            $data['sms_sender'], $data['email_from'], $data['logo'], $data['brand_tagline'], $data['brand_tagline_sw'],
            $data['footer_text'], $data['footer_text_sw'], $data['footer_credit'], $data['footer_credit_sw'], $data['footer_links']
        );
        $data['settings'] = $settings;
        $oldLogo = $org->logo_path;
        if ($request->hasFile('logo')) $data['logo_path'] = $request->file('logo')->store('branding/'.$org->id, 'public');
        $org->update($data);
        if (isset($data['logo_path']) && $oldLogo) Storage::disk('public')->delete($oldLogo);
        $this->logActivity('settings.updated', 'Updated application brand and integration settings', $org);

        return back()->with('success', __('Application, brand, messaging, and payment preferences saved.'));
    }

    private function parseFooterLinks(string $value): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $value))
            ->map(fn ($line) => trim($line))->filter()->take(6)->map(function ($line) {
                [$label, $url] = array_pad(explode('|', $line, 2), 2, null);
                $label = trim($label ?? '');
                $url = trim($url ?? '');
                abort_if($label === '' || mb_strlen($label) > 80 || ! preg_match('/^(#[A-Za-z][A-Za-z0-9_-]*|\/(?!\/)[A-Za-z0-9_\-\/?&%=.#]*)$/', $url), 422, __('Each footer link must use the format Label|#section or Label|/internal-path.'));

                return ['label' => $label, 'url' => $url];
            })->values()->all();
    }

    public function createOrganization(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'super_admin', 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'owner_name' => ['required', 'string', 'max:140'],
            'owner_email' => ['required', 'email', 'unique:users,email'],
        ]);
        DB::transaction(function () use ($data) {
            $org = Organization::create([
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
                'brand_name' => $data['name'],
            ]);
            $owner = User::create([
                'organization_id' => $org->id,
                'name' => $data['owner_name'],
                'email' => $data['owner_email'],
                'role' => 'owner',
                'password' => Str::random(32),
            ]);
            Password::sendResetLink(['email' => $owner->email]);
        });

        return back()->with('success', __('Customer workspace and owner account created.'));
    }
}

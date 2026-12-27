<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Lead;
use App\Models\Property;
use App\Models\RentalApplication;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PublicApplicationController extends Controller
{
    public function create(Request $request, Property $property, Unit $unit): View
    {
        $this->authorizePublicUnit($property, $unit);
        [$start, $end] = $this->requestedDates($request, false);
        $this->ensureAvailable($unit, $start, $end);

        return view('public.apply', [
            'property' => $property->loadMissing('organization'),
            'unit' => $unit,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'applicant' => Auth::user(),
        ]);
    }

    public function store(Request $request, Property $property, Unit $unit): RedirectResponse
    {
        $this->authorizePublicUnit($property, $unit);
        $user = Auth::user();
        abort_if($user && $user->role !== 'tenant', 403, __('Only a tenant account can submit a rental application.'));
        $guest = ! $user;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'max:190', $guest ? Rule::unique('users', 'email') : Rule::in([$user->email])],
            'phone' => ['required', 'string', 'max:50'],
            'password' => [$guest ? 'required' : 'nullable', 'string', 'min:8', 'confirmed'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'national_id' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'size:2'],
            'emergency_contact_name' => ['required', 'string', 'max:140'],
            'emergency_contact_phone' => ['required', 'string', 'max:50'],
            'employer' => ['nullable', 'string', 'max:140'],
            'occupation' => ['nullable', 'string', 'max:140'],
            'income' => ['required', 'numeric', 'min:0'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'identity_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'proof_of_income' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'address_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'consent' => ['accepted'],
        ], [], $this->attributeNames());

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();
        $this->ensureAvailable($unit, $start, $end);

        $folder = 'kyc/'.$property->organization_id.'/'.strtolower((string) \Illuminate\Support\Str::ulid());
        $documents = [];
        $storedPaths = [];

        try {
            foreach ([
                'identity_document' => __('Identity document'),
                'proof_of_income' => __('Proof of income'),
                'address_document' => __('Proof of address'),
            ] as $field => $label) {
                if (! $request->hasFile($field)) continue;
                $file = $request->file($field);
                $path = $file->store($folder, 'local');
                $storedPaths[] = $path;
                $documents[] = ['label' => $label, 'path' => $path, 'original_name' => $file->getClientOriginalName()];
            }

            $application = DB::transaction(function () use ($request, $data, $property, $unit, $user, $guest, $start, $end, $documents) {
                $lockedUnit = Unit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
                $lockedUnit->load('leases');
                $this->ensureAvailable($lockedUnit, $start, $end);

                $profile = [
                    'name' => $data['name'], 'phone' => $data['phone'], 'date_of_birth' => $data['date_of_birth'],
                    'national_id' => $data['national_id'], 'address' => $data['address'], 'city' => $data['city'],
                    'country' => strtoupper($data['country']), 'emergency_contact_name' => $data['emergency_contact_name'],
                    'emergency_contact_phone' => $data['emergency_contact_phone'], 'employer' => $data['employer'] ?? null,
                    'occupation' => $data['occupation'] ?? null, 'locale' => app()->getLocale(),
                ];

                if ($guest) {
                    $user = User::create($profile + [
                        'organization_id' => $property->organization_id, 'email' => strtolower($data['email']),
                        'role' => 'tenant', 'password' => $data['password'], 'is_active' => true, 'email_verified_at' => now(),
                    ]);
                } else {
                    $user->update($profile);
                }

                $duplicate = RentalApplication::where('user_id', $user->id)->where('unit_id', $unit->id)
                    ->whereIn('status', ['submitted', 'under_review'])
                    ->whereDate('desired_starts_on', '<=', $end->toDateString())
                    ->whereDate('desired_ends_on', '>=', $start->toDateString())->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['unit' => __('You already have a pending application for this unit and period.')]);
                }

                $lead = Lead::create([
                    'organization_id' => $property->organization_id, 'property_id' => $property->id,
                    'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                    'message' => $data['notes'] ?? null, 'status' => 'application', 'follow_up_at' => now()->addDay(),
                ]);

                return RentalApplication::create([
                    'organization_id' => $property->organization_id, 'property_id' => $property->id,
                    'unit_id' => $unit->id, 'lead_id' => $lead->id, 'user_id' => $user->id,
                    'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                    'income' => $data['income'], 'answers' => ['notes' => $data['notes'] ?? null],
                    'documents' => $documents, 'desired_starts_on' => $start, 'desired_ends_on' => $end,
                    'status' => 'submitted',
                ]);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($guest) {
            Auth::login($application->user);
            $request->session()->regenerate();
        }

        AppNotification::create([
            'organization_id' => $application->organization_id, 'user_id' => $application->user_id,
            'title' => __('Application received'),
            'body' => __('Your application for :property, unit :unit has been received.', ['property' => $property->name, 'unit' => $unit->unit_number]),
            'type' => 'leasing',
        ]);

        return redirect()->route('dashboard')->with('success', __('Your tenant account and application have been saved. The property team can now review your details and KYC documents.'));
    }

    public function download(RentalApplication $application, int $document): StreamedResponse
    {
        $this->authorizeOrganization($application);
        $this->authorizeModule('leasing');
        $record = $application->documents[$document] ?? null;
        abort_unless($record && Storage::disk('local')->exists($record['path']), 404);

        return Storage::disk('local')->download($record['path'], basename($record['original_name'] ?? 'kyc-document'));
    }

    private function authorizePublicUnit(Property $property, Unit $unit): void
    {
        $property->loadMissing('organization');
        abort_unless(
            $property->is_listed && $property->status === 'active' && $property->organization?->website_live
                && $property->listing_type !== 'sale' && (int) $unit->property_id === (int) $property->id,
            404
        );
    }

    private function ensureAvailable(Unit $unit, CarbonInterface $start, CarbonInterface $end): void
    {
        if (! $unit->isAvailableFor($start, $end)) {
            throw ValidationException::withMessages(['unit' => __('This unit is not available for the selected dates. Return to the property list and choose another unit or period.')]);
        }
    }

    private function requestedDates(Request $request, bool $required): array
    {
        $data = $request->validate([
            'start_date' => [$required ? 'required' : 'nullable', 'date', 'after_or_equal:today'],
            'end_date' => [$required ? 'required' : 'nullable', 'date', 'after:start_date'],
        ]);
        $start = Carbon::parse($data['start_date'] ?? today()->toDateString())->startOfDay();
        $end = Carbon::parse($data['end_date'] ?? today()->addYear()->toDateString())->startOfDay();

        return [$start, $end];
    }

    private function attributeNames(): array
    {
        return [
            'name' => __('full name'), 'phone' => __('phone number'), 'date_of_birth' => __('date of birth'),
            'national_id' => __('national ID or passport number'), 'address' => __('residential address'),
            'emergency_contact_name' => __('emergency contact name'), 'emergency_contact_phone' => __('emergency contact phone'),
            'income' => __('monthly income'), 'start_date' => __('move-in date'), 'end_date' => __('lease end date'),
            'identity_document' => __('identity document'), 'proof_of_income' => __('proof of income'),
            'address_document' => __('proof of address'), 'consent' => __('consent'),
        ];
    }
}

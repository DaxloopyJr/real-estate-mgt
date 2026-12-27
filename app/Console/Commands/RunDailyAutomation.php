<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\PreventiveMaintenance;
use App\Models\RentReview;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RunDailyAutomation extends Command
{
    protected $signature = 'smarttenant:daily';
    protected $description = 'Create recurring invoices, apply late fees, expire leads, and schedule preventive maintenance';

    public function handle(): int
    {
        $created = 0;
        Lease::with('unit', 'tenant')->where('status', 'active')->chunkById(100, function ($leases) use (&$created) {
            foreach ($leases as $lease) {
                if ($lease->starts_on->gt(today())) continue;
                $exists = Invoice::where('lease_id', $lease->id)->whereBetween('issue_date', [today()->startOfMonth(), today()->endOfMonth()])->exists();
                if ($exists) continue;
                Invoice::create([
                    'organization_id' => $lease->organization_id,
                    'lease_id' => $lease->id,
                    'tenant_id' => $lease->tenant_id,
                    'number' => 'INV-'.today()->format('Ym').'-'.Str::upper(Str::random(8)),
                    'description' => 'Monthly rent — '.today()->format('F Y'),
                    'issue_date' => today(),
                    'due_date' => today()->addDays(5),
                    'subtotal' => $lease->rent,
                    'total' => $lease->rent,
                    'pay_token' => Str::random(64),
                ]);
                $created++;
            }
        });

        $rentChanges = 0;
        RentReview::with('lease.tenant')->where('status', 'approved')->where('effective_on', '<=', today())->chunkById(100, function ($reviews) use (&$rentChanges) {
            foreach ($reviews as $review) {
                if (! $review->lease || $review->lease->status !== 'active' || (float) $review->lease->rent === (float) $review->proposed_rent) continue;
                $review->lease->update(['rent' => $review->proposed_rent]);
                AppNotification::create(['organization_id' => $review->organization_id, 'user_id' => $review->lease->tenant_id, 'title' => __('Reviewed rent is now effective'), 'body' => __('Your lease rent has been updated to ').number_format((float) $review->proposed_rent, 2).'.', 'type' => 'lease']);
                $rentChanges++;
            }
        });

        $lateFees = 0;
        Invoice::with('lease.unit.property.organization')->where('status', 'open')->where('late_fee', 0)->where('due_date', '<', today())->chunkById(100, function ($invoices) use (&$lateFees) {
            foreach ($invoices as $invoice) {
                $percent = $invoice->lease->unit->property->organization->settings['late_fee_percent'] ?? 5;
                $fee = round((float) $invoice->subtotal * $percent / 100, 2);
                $invoice->update(['late_fee' => $fee, 'total' => (float) $invoice->subtotal + (float) $invoice->tax + $fee]);
                AppNotification::create(['organization_id' => $invoice->organization_id, 'user_id' => $invoice->tenant_id, 'title' => __('Late fee applied'), 'body' => __('A late fee was applied to ').$invoice->number.'.', 'type' => 'payment']);
                $lateFees++;
            }
        });

        $expired = Lead::whereNotIn('status', ['closed', 'expired'])->where('expires_at', '<', now())->update(['status' => 'expired']);

        $maintenance = 0;
        PreventiveMaintenance::with('unit')->where('next_run_on', '<=', today())->chunkById(100, function ($schedules) use (&$maintenance) {
            foreach ($schedules as $schedule) {
                $lease = Lease::where('unit_id', $schedule->unit_id)->where('status', 'active')->first();
                if (! $lease) continue;
                MaintenanceRequest::create([
                    'organization_id' => $schedule->organization_id,
                    'unit_id' => $schedule->unit_id,
                    'tenant_id' => $lease->tenant_id,
                    'maintainer_id' => $schedule->maintainer_id,
                    'title' => $schedule->title,
                    'description' => 'Automatically created preventive maintenance job.',
                    'status' => $schedule->maintainer_id ? 'assigned' : 'open',
                ]);
                $schedule->update(['next_run_on' => today()->addDays($schedule->frequency_days)]);
                $maintenance++;
            }
        });

        $this->info("Created {$created} invoices, applied {$rentChanges} rent reviews and {$lateFees} late fees, expired {$expired} leads, scheduled {$maintenance} maintenance jobs.");
        return self::SUCCESS;
    }
}

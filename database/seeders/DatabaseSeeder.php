<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Agreement;
use App\Models\AppNotification;
use App\Models\BankTransaction;
use App\Models\ContactEntry;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Inspection;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\MasterData;
use App\Models\Message;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Poll;
use App\Models\Property;
use App\Models\RentalApplication;
use App\Models\RentReview;
use App\Models\Review;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\Unit;
use App\Models\UtilityBill;
use App\Models\WebsiteContent;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use App\Models\User;
use App\Models\VisitorPass;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(LocationSeeder::class);

        $org = Organization::create([
            'name' => 'Northstar Estates',
            'slug' => 'northstar-estates',
            'brand_name' => 'Northstar Living',
            'primary_color' => '#0064E6',
            'currency' => 'USD',
            'website_live' => true,
            'settings' => [
                'late_fee_percent' => 5, 'reminder_days' => [3, 1, -1, -7],
                'brand_tagline' => 'Property, together.', 'brand_tagline_sw' => 'Mali, kwa pamoja.',
                'footer_text' => 'Homes and property operations, connected with care.',
                'footer_text_sw' => 'Nyumba na uendeshaji wa mali, zikiunganishwa kwa utunzaji.',
                'footer_credit' => 'Northstar Living', 'footer_credit_sw' => 'Northstar Living',
            ],
        ]);

        $users = collect([
            'owner' => ['Maya Thompson', 'owner@smarttenant.test'],
            'staff' => ['Sofia Chen', 'manager@smarttenant.test'],
            'tenant' => ['Amina Joseph', 'tenant@smarttenant.test'],
            'maintainer' => ['Daniel Reeves', 'maintainer@smarttenant.test'],
            'landlord' => ['Elias Laurent', 'landlord@smarttenant.test'],
        ])->mapWithKeys(fn ($data, $role) => [
            $role => User::create([
                'organization_id' => $org->id,
                'name' => $data[0],
                'email' => $data[1],
                'phone' => '+1 202 555 0142',
                'role' => $role,
                'password' => 'demo1234',
                'email_verified_at' => now(),
            ]),
        ]);

        User::create([
            'name' => 'Platform Admin',
            'email' => 'admin@smarttenant.test',
            'role' => 'super_admin',
            'password' => 'demo1234',
            'email_verified_at' => now(),
        ]);

        $junction = Property::create([
            'organization_id' => $org->id,
            'landlord_id' => $users['landlord']->id,
            'name' => 'Junction House',
            'slug' => 'junction-house',
            'type' => 'Apartment building',
            'description' => 'Light-filled city apartments with considered shared spaces, secure access, and responsive on-site care.',
            'address' => '48 Mercer Avenue',
            'city' => 'Austin',
            'country' => 'US',
            'amenities' => ['Gym', 'Resident lounge', 'Bike storage', 'Secure entry'],
            'advantages' => ['Walk to transit', 'Pet friendly', 'On-site maintenance'],
            'listing_type' => 'rent',
            'rent_price' => 1250,
        ]);

        $palm = Property::create([
            'organization_id' => $org->id,
            'name' => 'Palm Court',
            'slug' => 'palm-court',
            'type' => 'Townhomes',
            'description' => 'Quiet courtyard homes with private entrances, generous storage, and landscaped outdoor space.',
            'address' => '17 Willow Lane',
            'city' => 'Austin',
            'country' => 'US',
            'amenities' => ['Pool', 'Community hall', 'Parking'],
            'advantages' => ['Private entrance', 'Courtyard view'],
            'listing_type' => 'rent',
            'rent_price' => 1480,
        ]);

        $unit = Unit::create([
            'property_id' => $junction->id,
            'unit_number' => '4B',
            'floor' => '4',
            'bedrooms' => 2,
            'bathrooms' => 2,
            'rent' => 1250,
            'deposit' => 1250,
            'status' => 'occupied',
        ]);

        Unit::insert([
            ['property_id' => $junction->id, 'unit_number' => '3A', 'floor' => '3', 'bedrooms' => 1, 'bathrooms' => 1, 'rent' => 980, 'deposit' => 980, 'status' => 'vacant', 'created_at' => now(), 'updated_at' => now()],
            ['property_id' => $junction->id, 'unit_number' => '5C', 'floor' => '5', 'bedrooms' => 2, 'bathrooms' => 2, 'rent' => 1320, 'deposit' => 1320, 'status' => 'occupied', 'created_at' => now(), 'updated_at' => now()],
            ['property_id' => $palm->id, 'unit_number' => 'P-02', 'floor' => 'Ground', 'bedrooms' => 3, 'bathrooms' => 2, 'rent' => 1480, 'deposit' => 1500, 'status' => 'vacant', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $lease = Lease::create([
            'organization_id' => $org->id,
            'unit_id' => $unit->id,
            'tenant_id' => $users['tenant']->id,
            'landlord_id' => $users['landlord']->id,
            'starts_on' => now()->subMonths(8)->startOfMonth(),
            'ends_on' => now()->addMonths(4)->endOfMonth(),
            'rent' => 1250,
            'deposit' => 1250,
            'status' => 'active',
            'renewal_offer' => ['rent' => 1290, 'months' => 12, 'message' => 'Renew before 15 January to keep your preferred parking space.'],
            'renewal_offered_at' => now()->subDays(2),
            'renewal_token' => Str::random(64),
            'signed_at' => now()->subMonths(8),
        ]);

        $open = Invoice::create([
            'organization_id' => $org->id,
            'lease_id' => $lease->id,
            'tenant_id' => $users['tenant']->id,
            'number' => 'INV-'.now()->format('Ym').'-04B',
            'description' => 'Monthly rent — '.now()->format('F Y'),
            'issue_date' => now()->startOfMonth(),
            'due_date' => now()->addDays(5),
            'subtotal' => 1250,
            'total' => 1250,
            'status' => 'open',
            'pay_token' => Str::random(64),
        ]);

        $overdue = Invoice::create([
            'organization_id' => $org->id,
            'lease_id' => $lease->id,
            'tenant_id' => $users['tenant']->id,
            'number' => 'INV-'.now()->subMonth()->format('Ym').'-04B',
            'description' => 'Monthly rent — '.now()->subMonth()->format('F Y'),
            'issue_date' => now()->subMonth()->startOfMonth(),
            'due_date' => now()->subDays(12),
            'subtotal' => 1250,
            'late_fee' => 62.50,
            'total' => 1312.50,
            'status' => 'open',
            'pay_token' => Str::random(64),
        ]);

        $paid = Invoice::create([
            'organization_id' => $org->id,
            'lease_id' => $lease->id,
            'tenant_id' => $users['tenant']->id,
            'number' => 'INV-'.now()->subMonths(2)->format('Ym').'-04B',
            'description' => 'Monthly rent — '.now()->subMonths(2)->format('F Y'),
            'issue_date' => now()->subMonths(2)->startOfMonth(),
            'due_date' => now()->subMonths(2)->addDays(3),
            'subtotal' => 1250,
            'total' => 1250,
            'amount_paid' => 1250,
            'status' => 'paid',
            'paid_at' => now()->subMonths(2)->addDays(2),
            'pay_token' => Str::random(64),
        ]);

        $bankPayment = Payment::create([
            'organization_id' => $org->id,
            'invoice_id' => $paid->id,
            'tenant_id' => $users['tenant']->id,
            'amount' => 1250,
            'method' => 'bank_transfer',
            'reference' => 'BANK-982714',
            'paid_at' => $paid->paid_at,
        ]);

        $repair = MaintenanceRequest::create([
            'organization_id' => $org->id,
            'unit_id' => $unit->id,
            'tenant_id' => $users['tenant']->id,
            'maintainer_id' => $users['maintainer']->id,
            'title' => 'Kitchen tap is leaking',
            'description' => 'A steady drip starts beneath the sink after the tap is used. The cabinet floor is dry at the moment.',
            'priority' => 'normal',
            'status' => 'assigned',
            'preferred_visit_at' => now()->addDay()->setTime(14, 0),
            'safe_tips' => 'Turn off the isolation valve beneath the sink if water begins pooling. Avoid using the cabinet for electrical devices.',
        ]);

        MaintenanceRequest::create([
            'organization_id' => $org->id,
            'unit_id' => $unit->id,
            'tenant_id' => $users['tenant']->id,
            'maintainer_id' => $users['maintainer']->id,
            'title' => 'Bedroom window latch',
            'description' => 'The latch no longer holds the window closed.',
            'priority' => 'high',
            'status' => 'in_progress',
            'preferred_visit_at' => now()->addHours(4),
            'labor_hours' => 0.5,
        ]);

        MaintenanceRequest::create([
            'organization_id' => $org->id,
            'unit_id' => $unit->id,
            'tenant_id' => $users['tenant']->id,
            'maintainer_id' => $users['maintainer']->id,
            'title' => 'Replace hallway light',
            'description' => 'Hallway bulb and fitting checked and replaced.',
            'priority' => 'low',
            'status' => 'completed',
            'cost' => 35,
            'labor_hours' => 0.75,
            'rating' => 5,
            'completed_at' => now()->subDays(6),
        ]);

        Agreement::create([
            'organization_id' => $org->id,
            'lease_id' => $lease->id,
            'title' => 'Residential Lease — Junction House 4B',
            'body' => "This residential lease records the agreement between Northstar Estates and Amina Joseph for Junction House, Unit 4B.\n\nThe tenant agrees to pay the stated monthly rent by the due date, keep the home in reasonable condition, and report maintenance promptly. Northstar Estates agrees to provide essential services, reasonable notice before non-emergency visits, and timely handling of repairs.\n\nThe security deposit is recorded separately. Local housing law takes precedence where a clause conflicts with mandatory tenant protections.",
            'status' => 'pending',
        ]);

        Inspection::create([
            'organization_id' => $org->id,
            'unit_id' => $unit->id,
            'lease_id' => $lease->id,
            'inspector_id' => $users['staff']->id,
            'type' => 'routine',
            'scheduled_at' => now()->addDays(3)->setTime(10, 30),
            'rooms' => ['Kitchen' => 'No visible issues', 'Bathroom' => 'Check sealant', 'Bedroom' => 'No visible issues'],
            'status' => 'scheduled',
        ]);

        Storage::disk('public')->put('documents/insurance-note.txt', "Northstar Living — tenant document\nRenters insurance certificate placeholder for demonstration.\nReplace with the tenant's signed insurance PDF in production.");
        Document::create([
            'organization_id' => $org->id,
            'user_id' => $users['tenant']->id,
            'lease_id' => $lease->id,
            'name' => 'Renters insurance certificate',
            'type' => 'insurance',
            'path' => 'documents/insurance-note.txt',
            'expires_at' => now()->addDays(24),
        ]);

        Notice::create([
            'organization_id' => $org->id,
            'property_id' => $junction->id,
            'title' => 'Water maintenance on Saturday',
            'body' => 'The building water supply will be paused from 10:00 to 11:30 for valve servicing. We will post an update when work is complete.',
            'published_at' => now()->subHours(3),
        ]);

        $gym = Facility::create(['organization_id' => $org->id, 'property_id' => $junction->id, 'name' => 'Fitness studio', 'capacity' => 8, 'opens_at' => '06:00', 'closes_at' => '22:00']);
        $hall = Facility::create(['organization_id' => $org->id, 'property_id' => $junction->id, 'name' => 'Community hall', 'capacity' => 40, 'opens_at' => '08:00', 'closes_at' => '23:00', 'slot_minutes' => 120]);
        Facility::create(['organization_id' => $org->id, 'property_id' => $palm->id, 'name' => 'Pool deck', 'capacity' => 20, 'opens_at' => '07:00', 'closes_at' => '20:00']);

        FacilityBooking::create([
            'facility_id' => $gym->id,
            'tenant_id' => $users['tenant']->id,
            'starts_at' => now()->addDay()->setTime(18, 0),
            'ends_at' => now()->addDay()->setTime(19, 0),
        ]);

        VisitorPass::create([
            'organization_id' => $org->id,
            'unit_id' => $unit->id,
            'tenant_id' => $users['tenant']->id,
            'visitor_name' => 'Nia Joseph',
            'valid_from' => now()->addDay()->setTime(12, 0),
            'valid_until' => now()->addDay()->setTime(20, 0),
            'pass_code' => 'GATE-8241',
        ]);

        Poll::create([
            'organization_id' => $org->id,
            'property_id' => $junction->id,
            'question' => 'Which courtyard improvement should we schedule first?',
            'options' => ['More shaded seating', 'Herb garden beds', 'Outdoor work tables'],
            'closes_at' => now()->addDays(8),
        ]);

        $lead = Lead::create([
            'organization_id' => $org->id,
            'property_id' => $junction->id,
            'name' => 'Jon Bell',
            'email' => 'jon.bell@example.com',
            'phone' => '+1 202 555 0194',
            'message' => 'Interested in unit 3A and a viewing next Tuesday afternoon.',
            'status' => 'viewing_booked',
            'follow_up_at' => now()->addDays(2),
            'expires_at' => now()->addDays(21),
        ]);

        RentalApplication::create([
            'organization_id' => $org->id,
            'property_id' => $junction->id,
            'unit_id' => Unit::where('unit_number', '3A')->first()->id,
            'lead_id' => $lead->id,
            'name' => 'Olivia Martin',
            'email' => 'olivia.martin@example.com',
            'phone' => '+1 202 555 0188',
            'income' => 4200,
            'answers' => ['employment' => 'Product designer, Northline Studio', 'move_in' => now()->addMonth()->toDateString(), 'pets' => 'None'],
            'documents' => ['identity.pdf', 'income-proof.pdf'],
            'screening_score' => 86,
            'status' => 'screening',
        ]);

        Expense::insert([
            ['organization_id' => $org->id, 'property_id' => $junction->id, 'user_id' => $users['staff']->id, 'category' => 'Repairs', 'vendor' => 'Mercer Plumbing Co.', 'amount' => 180, 'expense_date' => now()->subDays(9)->toDateString(), 'notes' => 'Common area pipe repair', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $org->id, 'property_id' => $junction->id, 'user_id' => $users['staff']->id, 'category' => 'Utilities', 'vendor' => 'City Power', 'amount' => 342.60, 'expense_date' => now()->subDays(5)->toDateString(), 'notes' => 'Shared areas electricity', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $org->id, 'property_id' => $palm->id, 'user_id' => $users['staff']->id, 'category' => 'Landscaping', 'vendor' => 'Willow Garden Care', 'amount' => 240, 'expense_date' => now()->subDays(2)->toDateString(), 'notes' => 'Monthly courtyard care', 'created_at' => now(), 'updated_at' => now()],
        ]);

        AppNotification::insert([
            ['organization_id' => $org->id, 'user_id' => $users['tenant']->id, 'title' => 'Lease renewal is ready', 'body' => 'Your new 12-month offer is available to review.', 'type' => 'lease', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)],
            ['organization_id' => $org->id, 'user_id' => $users['tenant']->id, 'title' => 'Repair visit scheduled', 'body' => 'Daniel has been assigned to your kitchen tap request.', 'type' => 'maintenance', 'created_at' => now()->subHours(4), 'updated_at' => now()->subHours(4)],
            ['organization_id' => $org->id, 'user_id' => $users['owner']->id, 'title' => 'Two invoices need attention', 'body' => 'Collections are below this month’s target.', 'type' => 'collections', 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()],
        ]);

        foreach ([
            'property_type' => ['Apartment building', 'Townhomes', 'Single-family home', 'Commercial'],
            'amenity' => ['Gym', 'Resident lounge', 'Bike storage', 'Secure entry', 'Pool', 'Parking'],
            'advantage' => ['Walk to transit', 'Pet friendly', 'On-site maintenance', 'Private entrance'],
            'region' => ['Central', 'Northern', 'Coastal'],
            'rent_type' => ['Monthly', 'Annually', 'Custom'],
            'document_requirement' => ['Government identity', 'Proof of income', 'Renters insurance'],
            'expense_category' => ['Repairs', 'Utilities', 'Landscaping', 'Insurance', 'Management'],
        ] as $type => $names) {
            foreach ($names as $name) MasterData::create(['organization_id' => $org->id, 'type' => $type, 'name' => $name, 'is_active' => true]);
        }
        $operationsRole = Role::create(['organization_id' => $org->id, 'name' => 'Operations coordinator', 'permissions' => ['properties', 'units', 'tenants', 'maintenance', 'communication']]);
        $users['staff']->update(['custom_role_id' => $operationsRole->id]);
        UtilityBill::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'lease_id' => $lease->id, 'utility' => 'water', 'units_used' => 12.5, 'rate' => 2.4, 'amount' => 30, 'period_start' => now()->subMonth()->startOfMonth(), 'period_end' => now()->subMonth()->endOfMonth(), 'status' => 'draft']);
        BankTransaction::create(['organization_id' => $org->id, 'payment_id' => $bankPayment->id, 'bank_reference' => 'BANK-982714', 'transaction_date' => $bankPayment->paid_at, 'amount' => $bankPayment->amount, 'status' => 'reconciled', 'notes' => 'Tenant rent transfer']);
        $ticket = SupportTicket::create(['organization_id' => $org->id, 'user_id' => $users['tenant']->id, 'assigned_to' => $users['staff']->id, 'reference' => 'SUP-DEMO1001', 'subject' => 'Question about my renewal offer', 'description' => 'Could you confirm when the new parking arrangement starts?', 'priority' => 'normal', 'status' => 'in_progress']);
        TicketMessage::create(['organization_id' => $org->id, 'support_ticket_id' => $ticket->id, 'user_id' => $users['tenant']->id, 'body' => $ticket->description]);
        ContactEntry::create(['organization_id' => $org->id, 'user_id' => $users['tenant']->id, 'contact_name' => $users['tenant']->name, 'contact_type' => 'call', 'subject' => 'Renewal discussion', 'notes' => 'Tenant asked about the renewal and parking. Confirm the offer details.', 'follow_up_at' => now()->addDays(2)]);
        Message::create(['organization_id' => $org->id, 'sender_id' => $users['tenant']->id, 'recipient_id' => $users['staff']->id, 'body' => 'Hello Sofia, I have reviewed the renewal offer. Could we discuss it this week?']);
        Review::create(['organization_id' => $org->id, 'user_id' => $users['tenant']->id, 'property_id' => $junction->id, 'rating' => 5, 'title' => 'Responsive and caring team', 'body' => 'Maintenance updates are clear and the shared spaces are well looked after.', 'status' => 'approved']);
        RentReview::create(['organization_id' => $org->id, 'lease_id' => $lease->id, 'current_rent' => $lease->rent, 'proposed_rent' => 1290, 'effective_on' => today()->addMonth()->startOfMonth(), 'status' => 'pending', 'notes' => 'Annual portfolio rent review']);
        WebsitePage::create(['organization_id' => $org->id, 'title' => 'About Northstar Living', 'slug' => 'about', 'content' => 'Northstar Living provides carefully managed homes with responsive resident support.', 'status' => 'published']);
        WebsitePost::create([
            'organization_id' => $org->id, 'title' => 'A simple guide to your move-in inspection',
            'title_sw' => 'Mwongozo rahisi wa ukaguzi wakati wa kuhama',
            'slug' => 'move-in-inspection-guide',
            'excerpt' => 'How room notes and signatures protect both resident and owner.',
            'excerpt_sw' => 'Jinsi maelezo ya vyumba na saini zinavyomlinda mkazi na mmiliki.',
            'body' => 'Review each room, add clear notes, and keep the signed inspection record with your tenancy documents.',
            'body_sw' => 'Kagua kila chumba, andika maelezo wazi, na hifadhi rekodi iliyosainiwa pamoja na nyaraka zako za upangaji.',
            'status' => 'published', 'published_at' => now(),
        ]);
        WebsiteContent::create(['organization_id' => $org->id, 'type' => 'banner', 'title' => 'Homes with responsive support', 'title_sw' => 'Nyumba zenye msaada wa haraka', 'body' => 'Explore available Northstar Living homes.', 'body_sw' => 'Chunguza nyumba za Northstar Living zinazopatikana.', 'sort_order' => 1, 'is_active' => true, 'settings' => []]);
        WebsiteContent::create(['organization_id' => $org->id, 'type' => 'home_section', 'title' => 'Resident-first management', 'title_sw' => 'Usimamizi unaowaweka wakazi mbele', 'body' => 'Clear payments, documented maintenance, and straightforward communication.', 'body_sw' => 'Malipo wazi, matengenezo yaliyorekodiwa, na mawasiliano rahisi.', 'sort_order' => 2, 'is_active' => true, 'settings' => []]);
        WebsiteContent::create(['organization_id' => $org->id, 'type' => 'journal_heading', 'title' => 'From the journal.', 'title_sw' => 'Kutoka kwenye jarida.', 'body' => 'Notes for better living', 'body_sw' => 'Maelezo kwa maisha bora', 'sort_order' => 3, 'is_active' => true, 'settings' => []]);
        ActivityLog::create(['organization_id' => $org->id, 'user_id' => $users['owner']->id, 'action' => 'workspace.seeded', 'description' => 'Initialized the demonstration workspace', 'ip_address' => '127.0.0.1']);
    }
}

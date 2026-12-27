<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\RentalApplication;
use App\Models\Unit;
use App\Models\User;
use App\Models\WebsiteContent;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicWebsiteEnhancementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_language_switch_translates_public_content_and_persists_for_a_user(): void
    {
        $this->post('/locale', ['locale' => 'sw'])->assertSessionHas('locale', 'sw');
        $this->get('/')->assertOk()
            ->assertSee('Angalia upatikanaji')
            ->assertSee('Mwongozo rahisi wa ukaguzi wakati wa kuhama')
            ->assertSee('Ona zaidi');

        $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($owner)->post('/locale', ['locale' => 'sw']);
        $this->assertSame('sw', $owner->refresh()->locale);
        $this->get('/dashboard')->assertSee('Mkusanyiko wa mali');
        $this->get('/applications')->assertOk()
            ->assertSee('<h1>Watajwa na maombi</h1>', false)
            ->assertSee('class="sidebar-link active"', false);

        $this->post('/locale', ['locale' => 'en']);
        $this->get('/applications')->assertOk()
            ->assertSee('<h1>Leads &amp; applications</h1>', false);
    }

    public function test_search_filters_properties_and_uses_real_lease_date_overlap(): void
    {
        $start = today()->addWeek()->toDateString();
        $end = today()->addYear()->toDateString();
        $property = Property::where('name', 'Junction House')->firstOrFail();

        $this->get('/?search=1&q=Junction&start_date='.$start.'&end_date='.$end)
            ->assertOk()->assertSee('Junction House')
            ->assertSee('Unit', false)->assertSee('3A')
            ->assertSee('Currently occupied');

        $futureStart = today()->addMonths(5)->toDateString();
        $futureEnd = today()->addMonths(17)->toDateString();
        $this->get('/?search=1&q=Junction&start_date='.$futureStart.'&end_date='.$futureEnd)
            ->assertOk()->assertSee(route('public.applications.create', [$property, Unit::where('unit_number', '4B')->firstOrFail(), 'start_date' => $futureStart, 'end_date' => $futureEnd]));

        $this->get('/?search=1&q=NoSuchPlace&start_date='.$start.'&end_date='.$end)
            ->assertOk()->assertSee('No homes match these dates and filters.')
            ->assertDontSee('Junction House');

        $this->get('/?search=1&start_date='.$end.'&end_date='.$start)
            ->assertSessionHasErrors('end_date');
    }

    public function test_property_modal_exposes_amenities_and_safe_unit_details_without_tenant_data(): void
    {
        $property = Property::where('name', 'Junction House')->firstOrFail();
        $unit = Unit::where('unit_number', '3A')->firstOrFail();

        $this->get('/')->assertOk()
            ->assertSee('Gym')->assertSee('Resident lounge')
            ->assertSee('data-bs-target="#propertyModal'.$property->id.'"', false)
            ->assertSee('Units and vacancy status')
            ->assertSee(route('public.applications.create', [$property, $unit]), false)
            ->assertDontSee('Amina Joseph')
            ->assertDontSee('renewal_token');
    }

    public function test_guest_can_register_as_tenant_and_submit_an_application_with_private_kyc(): void
    {
        Storage::fake('local');
        $property = Property::where('name', 'Palm Court')->firstOrFail();
        $unit = Unit::where('unit_number', 'P-02')->firstOrFail();

        $response = $this->post(route('public.applications.store', [$property, $unit]), $this->applicationPayload($unit));

        $response->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
        $user = User::where('email', 'new.tenant@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('tenant', $user->role);
        $this->assertSame($property->organization_id, $user->organization_id);
        $this->assertSame('NIDA-998877', $user->national_id);
        $this->assertSame('Arusha', $user->city);

        $application = RentalApplication::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('submitted', $application->status);
        $this->assertCount(2, $application->documents);
        $this->assertSame(today()->addMonth()->toDateString(), $application->desired_starts_on->toDateString());
        foreach ($application->documents as $document) {
            Storage::disk('local')->assertExists($document['path']);
        }
        $this->get('/media/'.$application->documents[0]['path'])->assertNotFound();
    }

    public function test_occupied_unit_rejects_an_overlapping_application(): void
    {
        Storage::fake('local');
        $property = Property::where('name', 'Junction House')->firstOrFail();
        $unit = Unit::where('unit_number', '4B')->firstOrFail();

        $this->post(route('public.applications.store', [$property, $unit]), $this->applicationPayload($unit, [
            'start_date' => today()->addWeek()->toDateString(),
            'end_date' => today()->addYear()->toDateString(),
        ]))->assertSessionHasErrors('unit');

        $this->assertDatabaseMissing('users', ['email' => 'new.tenant@example.test']);
    }

    public function test_approval_reuses_registered_tenant_and_requested_dates(): void
    {
        Storage::fake('local');
        $property = Property::where('name', 'Palm Court')->firstOrFail();
        $unit = Unit::where('unit_number', 'P-02')->firstOrFail();
        $this->post(route('public.applications.store', [$property, $unit]), $this->applicationPayload($unit));
        $application = RentalApplication::latest('id')->firstOrFail();
        $userId = $application->user_id;
        $userCount = User::count();
        $owner = User::where('role', 'owner')->firstOrFail();

        $this->actingAs($owner)->post(route('applications.approve', $application))
            ->assertSessionHasNoErrors();

        $this->assertSame($userCount, User::count());
        $this->assertSame('approved', $application->refresh()->status);
        $lease = Lease::where('tenant_id', $userId)->latest('id')->firstOrFail();
        $this->assertSame(today()->addMonth()->toDateString(), $lease->starts_on->toDateString());
        $this->assertSame(today()->addYear()->addMonth()->toDateString(), $lease->ends_on->toDateString());
        $this->assertSame('occupied', $unit->refresh()->status);
    }

    public function test_kyc_download_is_scoped_to_authorized_managers(): void
    {
        Storage::fake('local');
        $property = Property::where('name', 'Palm Court')->firstOrFail();
        $unit = Unit::where('unit_number', 'P-02')->firstOrFail();
        $this->post(route('public.applications.store', [$property, $unit]), $this->applicationPayload($unit));
        $application = RentalApplication::latest('id')->firstOrFail();
        $owner = User::where('role', 'owner')->firstOrFail();

        $this->actingAs($owner)->get(route('applications.documents.download', [$application, 0]))->assertOk();

        $otherOrganization = Organization::create(['name' => 'Other Org', 'slug' => 'other-org', 'brand_name' => 'Other Org']);
        $otherOwner = User::create(['organization_id' => $otherOrganization->id, 'name' => 'Other Owner', 'email' => 'other@example.test', 'role' => 'owner', 'password' => 'password']);
        $this->actingAs($otherOwner)->get(route('applications.documents.download', [$application, 0]))->assertNotFound();
    }

    public function test_branding_footer_and_logo_update_are_visible_and_image_route_needs_no_symlink(): void
    {
        Storage::fake('public');
        $owner = User::where('role', 'owner')->firstOrFail();

        $this->actingAs($owner)->patch('/settings', [
            'application_name' => 'Arusha Homes', 'brand_name' => 'Arusha Homes',
            'brand_tagline' => 'Local homes, personal care.', 'brand_tagline_sw' => 'Nyumba za nyumbani, huduma ya binafsi.',
            'primary_color' => '#123456', 'currency' => 'TZS', 'ai_provider' => 'fallback',
            'website_live' => '1', 'payment_mode' => 'demo',
            'footer_text' => 'A locally managed collection of homes.',
            'footer_credit' => 'Arusha Homes Limited', 'footer_links' => "Homes|#properties\nJournal|#journal",
            'logo' => UploadedFile::fake()->image('logo.png', 240, 240),
        ])->assertSessionHasNoErrors();

        $organization = Organization::where('website_live', true)->firstOrFail();
        $this->assertSame('Arusha Homes', $organization->brand_name);
        $this->assertSame('Arusha Homes Limited', $organization->settings['footer_credit']);
        Storage::disk('public')->assertExists($organization->logo_path);
        $this->get(route('public.media', $organization->logo_path))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/')->assertOk()->assertSee('Arusha Homes Limited')->assertSee('Local homes, personal care.')->assertDontSee('Powered by');
    }

    public function test_journal_post_can_be_edited_with_swahili_body_and_working_image(): void
    {
        Storage::fake('public');
        $owner = User::where('role', 'owner')->firstOrFail();
        $post = WebsitePost::firstOrFail();

        $this->actingAs($owner)->patch(route('admin.posts.update', $post), [
            'title' => 'A complete moving guide', 'title_sw' => 'Mwongozo kamili wa kuhama',
            'excerpt' => 'Plan your move.', 'excerpt_sw' => 'Panga kuhama kwako.',
            'body' => 'Full English article body.', 'body_sw' => 'Makala kamili ya Kiswahili.',
            'status' => 'published', 'published_at' => now()->format('Y-m-d H:i:s'),
            'image' => UploadedFile::fake()->image('journal.webp', 900, 600),
        ])->assertSessionHasNoErrors();

        $post->refresh();
        $this->assertSame('Mwongozo kamili wa kuhama', $post->title_sw);
        Storage::disk('public')->assertExists($post->image_path);
        $this->get(route('public.media', $post->image_path))->assertOk();
        $this->post('/locale', ['locale' => 'sw']);
        $this->get('/')->assertSee('Mwongozo kamili wa kuhama')->assertSee('Makala kamili ya Kiswahili')->assertSee('Soma makala');
    }

    public function test_published_pages_and_every_active_section_reach_the_correct_public_website(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $website = $owner->organization;

        $this->actingAs($owner)->post(route('admin.pages.store'), [
            'title' => 'Resident Charter',
            'content' => '<p>Guidance for <strong>every resident</strong>.</p><script>alert(1)</script>',
            'status' => 'published',
        ])->assertSessionHasNoErrors();
        $page = WebsitePage::where('title', 'Resident Charter')->firstOrFail();

        $this->actingAs($owner)->post(route('admin.content.store'), [
            'type' => 'home_section', 'title' => 'First additional section',
            'body' => '<p>First published section body.</p>', 'sort_order' => 800, 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $second = WebsiteContent::create([
            'organization_id' => $website->id, 'type' => 'home_section', 'title' => 'Second additional section',
            'body' => '<p>Second published section body.</p>', 'sort_order' => 900, 'is_active' => true, 'settings' => [],
        ]);
        WebsiteContent::create([
            'organization_id' => $website->id, 'type' => 'home_section', 'title' => 'Inactive private section',
            'body' => 'Must stay hidden.', 'sort_order' => 950, 'is_active' => false, 'settings' => [],
        ]);
        $draft = WebsitePage::create([
            'organization_id' => $website->id, 'title' => 'Draft policy', 'slug' => 'draft-policy',
            'content' => 'Unpublished content.', 'status' => 'draft',
        ]);
        $other = Organization::create(['name' => 'Other Live Website', 'slug' => 'other-live-website', 'brand_name' => 'Other Live Website', 'website_live' => true]);
        WebsiteContent::create([
            'organization_id' => $other->id, 'type' => 'home_section', 'title' => 'Other organization section',
            'body' => 'Must not leak into the current website.', 'sort_order' => 1, 'is_active' => true, 'settings' => [],
        ]);
        WebsitePage::create([
            'organization_id' => $other->id, 'title' => 'Other organization charter', 'slug' => $page->slug,
            'content' => 'Same slug, different organization.', 'status' => 'published',
        ]);
        $disabled = Organization::create(['name' => 'Disabled Website', 'slug' => 'disabled-website', 'brand_name' => 'Disabled Website', 'website_live' => false]);
        $disabledPage = WebsitePage::create([
            'organization_id' => $disabled->id, 'title' => 'Disabled public page', 'slug' => 'disabled-public-page',
            'content' => 'Unavailable.', 'status' => 'published',
        ]);

        $this->get('/')->assertOk()
            ->assertSee(route('public.pages.show', $page), false)
            ->assertSee('First additional section')
            ->assertSee('Second additional section')
            ->assertSee('id="section-'.$second->id.'"', false)
            ->assertDontSee('Inactive private section')
            ->assertDontSee('Other organization section')
            ->assertDontSee(route('public.pages.show', $draft), false);

        $this->actingAs($owner)->get(route('admin.website'))->assertOk()
            ->assertSee(route('public.pages.show', $page), false)
            ->assertSee('View website');
        $this->get(route('public.pages.show', $page))->assertOk()
            ->assertSee('Resident Charter')
            ->assertSee('<strong>every resident</strong>', false)
            ->assertDontSee('Same slug, different organization.')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('public.pages.show', $draft))->assertNotFound();
        $this->get(route('public.pages.show', $disabledPage))->assertNotFound();
    }

    public function test_public_media_route_rejects_unapproved_file_directories(): void
    {
        Storage::disk('public')->put('documents/private.txt', 'private');
        $this->get('/media/documents/private.txt')->assertNotFound();
    }

    private function applicationPayload(Unit $unit, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Neema Joseph', 'email' => 'new.tenant@example.test', 'phone' => '+255700000001',
            'password' => 'SecurePass123!', 'password_confirmation' => 'SecurePass123!',
            'date_of_birth' => '1995-06-15', 'national_id' => 'NIDA-998877',
            'address' => '12 Sokoine Road', 'city' => 'Arusha', 'country' => 'TZ',
            'emergency_contact_name' => 'Joseph Joseph', 'emergency_contact_phone' => '+255700000002',
            'employer' => 'Arusha Services', 'occupation' => 'Accountant', 'income' => 2500000,
            'start_date' => today()->addMonth()->toDateString(), 'end_date' => today()->addYear()->addMonth()->toDateString(),
            'notes' => 'Two adults and one child.', 'consent' => '1',
            'identity_document' => UploadedFile::fake()->image('identity.jpg'),
            'proof_of_income' => UploadedFile::fake()->create('income.pdf', 120, 'application/pdf'),
        ], $overrides);
    }
}

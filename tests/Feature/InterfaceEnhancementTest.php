<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InterfaceEnhancementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_configured_application_name_replaces_fixed_branding_and_powers_manifest(): void
    {
        $organization = Organization::firstOrFail();
        $organization->update(['application_name' => 'Nyumba Operations']);
        $legacyName = 'Smart'.' Tenant';

        $this->get('/login')->assertOk()->assertSee('Nyumba Operations')->assertDontSee($legacyName);
        $this->get('/')->assertOk()->assertSee('Nyumba Operations')->assertDontSee($legacyName);
        $this->get('/manifest.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('short_name', 'Nyumba Operations');
        $this->get('/offline')->assertOk()->assertSee('Nyumba Operations');

        $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($owner)->get('/properties')->assertOk()
            ->assertSee('Nyumba Operations')->assertDontSee($legacyName);
    }

    public function test_home_slider_contains_only_active_public_opted_in_properties_with_images(): void
    {
        Storage::fake('public');
        $organization = Organization::firstOrFail();
        $path = UploadedFile::fake()->image('slider.jpg', 1200, 800)->store('properties/'.$organization->id, 'public');
        $included = Property::create($this->propertyPayload($organization, [
            'name' => 'Slider Included Residence', 'thumbnail_path' => $path, 'show_in_slider' => true,
        ]));
        Property::create($this->propertyPayload($organization, [
            'name' => 'Slider Inactive Residence', 'thumbnail_path' => $path, 'show_in_slider' => true, 'status' => 'inactive',
        ]));
        Property::create($this->propertyPayload($organization, [
            'name' => 'Slider Unlisted Residence', 'thumbnail_path' => $path, 'show_in_slider' => true, 'is_listed' => false,
        ]));
        Property::create($this->propertyPayload($organization, [
            'name' => 'Slider Disabled Residence', 'thumbnail_path' => $path, 'show_in_slider' => false,
        ]));
        Property::create($this->propertyPayload($organization, [
            'name' => 'Slider Imageless Residence', 'show_in_slider' => true, 'thumbnail_path' => null, 'photos' => [],
        ]));

        $response = $this->get('/')->assertOk()
            ->assertSee('id="homePropertySlider"', false)
            ->assertSee(route('public.media', $path), false);
        $content = $response->getContent();
        $sliderStart = strpos($content, 'id="homePropertySlider"');
        $sliderEnd = strpos($content, 'public-hero-shade', $sliderStart);
        $slider = substr($content, $sliderStart, $sliderEnd - $sliderStart);
        $this->assertStringContainsString($included->name, $slider);
        foreach (['Slider Inactive Residence', 'Slider Unlisted Residence', 'Slider Disabled Residence', 'Slider Imageless Residence'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $slider);
        }
    }

    public function test_property_coordinates_slider_choice_and_complete_view_modal_are_saved_and_displayed(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $owner = User::where('role', 'owner')->firstOrFail();

        $this->actingAs($owner)->post(route('properties.store'), [
            'name' => 'Mapped Palm Residence', 'type' => 'Apartment building', 'status' => 'active',
            'description' => '<p>A mapped home with <strong>reliable</strong> management.</p>',
            'address' => '12 Sokoine Road', 'city' => 'Arusha', 'country' => 'TZ',
            'listing_type' => 'rent', 'rent_price' => 850000, 'sale_price' => null,
            'latitude' => -6.7924, 'longitude' => 39.2083, 'is_listed' => '1', 'show_in_slider' => '1',
        ])->assertSessionHasNoErrors();

        $property = Property::where('name', 'Mapped Palm Residence')->firstOrFail();
        $this->assertSame('-6.7924000', $property->latitude);
        $this->assertSame('39.2083000', $property->longitude);
        $this->assertTrue($property->show_in_slider);

        $this->actingAs($owner)->get(route('properties.index'))->assertOk()
            ->assertSee('id="propertyView'.$property->id.'"', false)
            ->assertSee('Complete property record')
            ->assertSee('-6.7924000')
            ->assertSee('39.2083000');

        $this->get('/')->assertOk()
            ->assertSee('View on map &amp; calculate distance', false)
            ->assertSee('data-latitude="-6.7924000"', false)
            ->assertSee('data-longitude="39.2083000"', false);

        $this->actingAs($owner)->post(route('properties.store'), [
            'name' => 'Invalid Coordinates', 'type' => 'Apartment', 'status' => 'active',
            'address' => '1 Test Road', 'city' => 'Arusha', 'country' => 'TZ', 'listing_type' => 'rent',
            'latitude' => 100, 'longitude' => 39.2,
        ])->assertSessionHasErrors('latitude');
    }

    public function test_tenant_photo_is_private_and_profile_record_uses_eight_accessible_tabs(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $tenant = User::where('role', 'tenant')->firstOrFail();
        $path = UploadedFile::fake()->image('tenant.jpg', 200, 200)->store('tenants/'.$tenant->organization_id, 'local');
        $tenant->update(['profile_photo_path' => $path]);
        $owner = User::where('role', 'owner')->firstOrFail();

        $this->actingAs($owner)->get(route('tenants.show', $tenant))->assertOk()
            ->assertSee(route('tenants.photo', $tenant), false)
            ->assertSee('id="tenantProfileTabs"', false)
            ->assertSee('id="tenantProfileContent"', false)
            ->assertSee('id="rent-history"', false);
        $this->assertSame(8, substr_count($this->actingAs($owner)->get(route('tenants.show', $tenant))->getContent(), 'role="tab"'));
        $this->actingAs($owner)->get(route('tenants.photo', $tenant))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/media/'.$path)->assertNotFound();

        $other = Organization::create(['name' => 'Other Org', 'slug' => 'other-org', 'brand_name' => 'Other Org']);
        $otherOwner = User::create(['organization_id' => $other->id, 'name' => 'Other Owner', 'email' => 'other-owner@example.test', 'role' => 'owner', 'password' => 'password']);
        $this->actingAs($otherOwner)->get(route('tenants.photo', $tenant))->assertNotFound();
    }

    public function test_rich_text_renderer_removes_scripts_event_handlers_and_unsafe_links(): void
    {
        $input = '<p onclick="alert(1)">Safe <strong>content</strong><script>alert(1)</script></p><a href="javascript:alert(1)">Bad link</a><a href="https://example.com">Good link</a>';
        $output = RichText::render($input);

        $this->assertStringContainsString('<strong>content</strong>', $output);
        $this->assertStringContainsString('https://example.com', $output);
        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('onclick', $output);
        $this->assertStringNotContainsString('javascript:', $output);
        $this->assertSame("Safe content\nBad linkGood link", RichText::plain($input));
        $this->assertSame("First line\nSecond line", RichText::plain('<p>First line<br>Second line</p>'));
    }

    public function test_rich_text_falls_back_safely_when_purifier_is_not_installed(): void
    {
        $renderer = var_export(base_path('app/Support/RichText.php'), true);
        $script = <<<PHP
require {$renderer};
\$input = '<p>Safe <strong>content</strong><script>alert(1)</script></p><a href="javascript:alert(1)">Link</a><p>Next</p>';
echo json_encode([
    'html' => \App\Support\RichText::render(\$input),
    'plain' => \App\Support\RichText::plain(\$input),
], JSON_THROW_ON_ERROR);
PHP;
        $process = new Process([PHP_BINARY, '-r', $script], base_path());
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame("Safe content<br />\nLink<br />\nNext", $result['html']);
        $this->assertSame("Safe content\nLink\nNext", $result['plain']);
        $this->assertStringNotContainsString('<script', $result['html']);
        $this->assertStringNotContainsString('javascript:', $result['html']);
    }

    public function test_new_interface_strings_are_localized_and_property_modal_has_no_else_directive(): void
    {
        $translations = json_decode(file_get_contents(base_path('lang/sw.json')), true, flags: JSON_THROW_ON_ERROR);
        $component = file_get_contents(resource_path('views/components/javascript-translations.blade.php'));
        preg_match_all("/^\\s*'((?:\\\\'|[^'])*)',\\s*$/m", $component, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $key) {
            $this->assertArrayHasKey($key, $translations);
        }
        $this->assertStringNotContainsString('Smart'.' Tenant', json_encode($translations, JSON_THROW_ON_ERROR));

        $home = file_get_contents(resource_path('views/home.blade.php'));
        $start = strpos($home, 'id="propertyModal{{ $property->id }}"');
        $end = strpos($home, "\n            @endforeach", $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $this->assertStringNotContainsString('@else', substr($home, $start, $end - $start));
    }

    private function propertyPayload(Organization $organization, array $overrides = []): array
    {
        return array_merge([
            'organization_id' => $organization->id,
            'slug' => 'property-'.str()->random(8),
            'name' => 'Test property',
            'type' => 'Apartment',
            'status' => 'active',
            'description' => 'Test property description',
            'address' => '12 Test Street',
            'city' => 'Arusha',
            'country' => 'TZ',
            'listing_type' => 'rent',
            'rent_price' => 500000,
            'is_listed' => true,
            'show_in_slider' => false,
            'photos' => [],
            'amenities' => [],
            'advantages' => [],
        ], $overrides);
    }
}

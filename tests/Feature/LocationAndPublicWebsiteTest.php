<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Organization;
use App\Models\Property;
use App\Models\Region;
use App\Models\User;
use App\Models\Village;
use App\Models\Ward;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationAndPublicWebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_supplied_location_hierarchy_is_seeded_with_fixed_parent_relationships(): void
    {
        $this->assertSame(31, Region::count());
        $this->assertSame(195, District::count());
        $this->assertSame(4334, Ward::count());
        $this->assertSame(19854, Village::count());

        $village = Village::with('ward.district.region')->findOrFail(19863);
        $this->assertSame('Ubangaa', $village->name);
        $this->assertSame(4339, $village->ward_id);
        $this->assertSame(196, $village->ward->district_id);
        $this->assertSame(31, $village->ward->district->region_id);
        $this->assertSame('Tanga', $village->ward->district->region->name);
    }

    public function test_location_seeder_is_repeatable_and_restores_supplied_values(): void
    {
        Region::findOrFail(1)->update(['name' => 'Changed region']);

        $this->seed(LocationSeeder::class);

        $this->assertSame('Arusha', Region::findOrFail(1)->name);
        $this->assertSame(31, Region::count());
        $this->assertSame(195, District::count());
        $this->assertSame(4334, Ward::count());
        $this->assertSame(19854, Village::count());
    }

    public function test_location_options_are_limited_to_the_requested_parent(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $outsideDistrict = District::where('region_id', '<>', 1)->firstOrFail();

        $this->actingAs($owner)->getJson('/locations/regions')
            ->assertOk()
            ->assertJsonCount(31);

        $response = $this->actingAs($owner)->getJson('/locations/children?parent_type=region&parent_id=1')
            ->assertOk()
            ->assertJsonFragment(['id' => 1, 'name' => 'Halmashauri ya Jiji la Arusha'])
            ->assertJsonMissing(['id' => $outsideDistrict->id, 'name' => $outsideDistrict->name]);

        $this->assertSame(
            District::where('region_id', 1)->where('is_active', true)->count(),
            count($response->json())
        );
    }

    public function test_owner_can_store_a_valid_property_location_hierarchy(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();

        $response = $this->actingAs($owner)->post('/properties', [
            'name' => 'Arusha Garden Homes',
            'type' => 'Apartment building',
            'status' => 'active',
            'address' => '12 Garden Street',
            'city' => 'Arusha',
            'country' => 'TZ',
            'listing_type' => 'rent',
            'region_id' => 1,
            'district_id' => 1,
            'ward_id' => 1,
            'village_id' => 1,
            'region' => 'Tampered name',
            'district' => 'Tampered name',
            'ward' => 'Tampered name',
            'village' => 'Tampered name',
        ]);

        $response->assertSessionHasNoErrors();
        $property = Property::where('name', 'Arusha Garden Homes')->firstOrFail();
        $this->assertSame(1, $property->region_id);
        $this->assertSame(1, $property->district_id);
        $this->assertSame(1, $property->ward_id);
        $this->assertSame(1, $property->village_id);
        $this->assertSame('Arusha', $property->region);
        $this->assertSame('Halmashauri ya Jiji la Arusha', $property->district);
        $this->assertSame('Baraa', $property->ward);
        $this->assertSame('Ilkirowa', $property->village);
    }

    public function test_property_rejects_a_child_from_another_parent(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $outsideDistrict = District::where('region_id', '<>', 1)->firstOrFail();

        $this->actingAs($owner)->post('/properties', [
            'name' => 'Invalid Location Property',
            'type' => 'Apartment building',
            'status' => 'active',
            'address' => '12 Garden Street',
            'city' => 'Arusha',
            'country' => 'TZ',
            'listing_type' => 'rent',
            'region_id' => 1,
            'district_id' => $outsideDistrict->id,
        ])->assertSessionHasErrors('district_id');

        $this->assertDatabaseMissing('properties', ['name' => 'Invalid Location Property']);
    }

    public function test_property_edit_preserves_unmatched_legacy_location_text(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $property = Property::firstOrFail();
        $property->update([
            'region_id' => null,
            'district_id' => null,
            'ward_id' => null,
            'village_id' => null,
            'region' => 'Arusha',
            'district' => 'Legacy market area',
            'ward' => 'Legacy ward',
            'village' => 'Legacy village',
        ]);

        $this->actingAs($owner)->get(route('properties.edit', $property))
            ->assertOk()
            ->assertSee('Saved entry: Legacy market area');

        $this->actingAs($owner)->patch(route('properties.update', $property), [
            'name' => $property->name,
            'type' => $property->type,
            'status' => $property->status,
            'address' => $property->address,
            'city' => $property->city,
            'country' => $property->country,
            'listing_type' => $property->listing_type,
            'region_id' => 1,
            'region' => 'Arusha',
            'district' => 'Legacy market area',
            'ward' => 'Legacy ward',
            'village' => 'Legacy village',
        ])->assertSessionHasNoErrors();

        $property->refresh();
        $this->assertSame(1, $property->region_id);
        $this->assertSame('Arusha', $property->region);
        $this->assertSame('Legacy market area', $property->district);
        $this->assertSame('Legacy ward', $property->ward);
        $this->assertSame('Legacy village', $property->village);
    }

    public function test_home_is_public_and_excludes_unlisted_inactive_and_disabled_organization_records(): void
    {
        $hiddenOrganization = Organization::create([
            'name' => 'Hidden Organization',
            'slug' => 'hidden-organization',
            'brand_name' => 'Hidden Homes',
            'website_live' => false,
        ]);
        Property::create([
            'organization_id' => $hiddenOrganization->id,
            'name' => 'Private Organization Property',
            'slug' => 'private-organization-property',
            'type' => 'Apartment building',
            'address' => '1 Private Road',
            'city' => 'Dodoma',
            'country' => 'TZ',
            'status' => 'active',
            'is_listed' => true,
            'listing_type' => 'rent',
        ]);
        Property::create([
            'organization_id' => Organization::where('website_live', true)->value('id'),
            'name' => 'Unlisted Public Property',
            'slug' => 'unlisted-public-property',
            'type' => 'Apartment building',
            'address' => '1 Private Road',
            'city' => 'Dodoma',
            'country' => 'TZ',
            'status' => 'active',
            'is_listed' => false,
            'listing_type' => 'rent',
        ]);
        Property::create([
            'organization_id' => Organization::where('website_live', true)->value('id'),
            'name' => 'Inactive Public Property',
            'slug' => 'inactive-public-property',
            'type' => 'Apartment building',
            'address' => '1 Private Road',
            'city' => 'Dodoma',
            'country' => 'TZ',
            'status' => 'inactive',
            'is_listed' => true,
            'listing_type' => 'rent',
        ]);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Junction House')
            ->assertSee('A simple guide to your move-in inspection')
            ->assertDontSee('Private Organization Property')
            ->assertDontSee('Unlisted Public Property')
            ->assertDontSee('Inactive Public Property')
            ->assertDontSee('Amina Joseph');

        $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($owner)->get('/')->assertOk()->assertSee('Open workspace');
    }

    public function test_login_has_no_sample_roles_or_demo_password(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Welcome back.')
            ->assertSee('Forgot password?')
            ->assertDontSee('Explore a ready-made role')
            ->assertDontSee('data-demo-email', false)
            ->assertDontSee('demo1234');
    }

    public function test_grouped_navigation_preserves_staff_permissions_and_breadcrumbs(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $this->actingAs($owner)->get('/properties')
            ->assertOk()
            ->assertSee('data-nav-group="property-portfolio"', false)
            ->assertSee('data-nav-group="resident-engagement"', false)
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('Property portfolio');

        $staff = User::where('role', 'staff')->firstOrFail();
        $this->actingAs($staff)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-nav-group="property-operations"', false)
            ->assertDontSee('data-nav-group="administration"', false)
            ->assertDontSee('Users & roles');

        $tenant = User::where('role', 'tenant')->firstOrFail();
        $this->actingAs($tenant)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-nav-group="my-home"', false)
            ->assertSee('data-nav-group="resident-community"', false)
            ->assertDontSee('data-nav-group="finance"', false);
    }
}

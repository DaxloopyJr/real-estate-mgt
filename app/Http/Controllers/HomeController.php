<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Property;
use App\Models\WebsiteContent;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use App\Support\Brand;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $searching = $request->boolean('search');
        $filters = $searching ? $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'max:80'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:30'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ], [], $this->attributeNames()) : [];

        $start = Carbon::parse($filters['start_date'] ?? today()->toDateString())->startOfDay();
        $end = Carbon::parse($filters['end_date'] ?? today()->addYear()->toDateString())->startOfDay();
        $publicOrganization = fn ($query) => $query->where('website_live', true);

        $propertyQuery = Property::query()
            ->select([
                'id', 'organization_id', 'name', 'slug', 'type', 'description', 'address', 'city', 'country',
                'region', 'district', 'ward', 'village', 'nearby', 'thumbnail_path', 'photos', 'amenities',
                'advantages', 'listing_type', 'rent_price', 'sale_price', 'latitude', 'longitude', 'show_in_slider',
            ])
            ->with([
                'organization:id,name,brand_name,currency,logo_path',
                'units' => fn ($query) => $query->select([
                    'id', 'property_id', 'unit_number', 'floor', 'bedrooms', 'bathrooms', 'kitchens',
                    'rent', 'deposit', 'status', 'rent_type', 'rent_duration',
                ])->orderBy('unit_number'),
                'units.leases' => fn ($query) => $query->select(['id', 'unit_id', 'starts_on', 'ends_on', 'status'])->where('status', 'active'),
            ])
            ->where('is_listed', true)
            ->where('status', 'active')
            ->whereHas('organization', $publicOrganization);

        if ($searching) {
            if ($search = trim($filters['q'] ?? '')) {
                $propertyQuery->where(function ($query) use ($search) {
                    foreach (['name', 'address', 'city', 'region', 'district', 'ward', 'village', 'nearby'] as $column) {
                        $query->orWhere($column, 'like', '%'.$search.'%');
                    }
                });
            }
            if (! empty($filters['type'])) {
                $propertyQuery->where('type', $filters['type']);
            }
            $propertyQuery->whereHas('units', function ($query) use ($start, $end, $filters) {
                $query->availableFor($start, $end);
                if (isset($filters['bedrooms']) && $filters['bedrooms'] !== null) {
                    $query->where('bedrooms', '>=', $filters['bedrooms']);
                }
            });
        }

        $properties = $propertyQuery->latest('id')->take(12)->get();
        $properties->each(function (Property $property) use ($start, $end) {
            $property->units->each(fn ($unit) => $unit->setAttribute('available_for_dates', $unit->isAvailableFor($start, $end)));
            $property->setAttribute('available_units_count', $property->units->where('available_for_dates', true)->count());
        });

        $sliderProperties = Property::query()
            ->select(['id', 'organization_id', 'name', 'type', 'city', 'region', 'thumbnail_path', 'photos'])
            ->with('organization:id,name,brand_name,application_name')
            ->where('is_listed', true)
            ->where('status', 'active')
            ->where('show_in_slider', true)
            ->whereHas('organization', $publicOrganization)
            ->where(fn ($query) => $query->whereNotNull('thumbnail_path')->orWhereNotNull('photos'))
            ->latest('id')
            ->take(16)
            ->get()
            ->map(function (Property $property) {
                $property->setAttribute('slider_image', $property->thumbnail_path ?: collect($property->photos ?? [])->first());

                return $property;
            })
            ->filter(fn (Property $property) => ! empty($property->slider_image))
            ->take(8)
            ->values();

        $website = Organization::query()->where('website_live', true)->orderBy('id')->first();
        $content = fn (string $type) => WebsiteContent::query()
            ->where('organization_id', $website?->id ?? 0)
            ->where('type', $type)
            ->where('is_active', true)
            ->whereHas('organization', $publicOrganization)
            ->orderBy('sort_order')
            ->orderBy('id');

        return view('home', [
            'properties' => $properties,
            'sliderProperties' => $sliderProperties,
            'banner' => $content('banner')->first(),
            'sections' => $content('home_section')->get(),
            'publicPages' => WebsitePage::query()
                ->where('organization_id', $website?->id ?? 0)
                ->where('status', 'published')
                ->orderBy('title')
                ->get(),
            'journalHeading' => $content('journal_heading')->first(),
            'posts' => WebsitePost::query()
                ->with(['organization:id,brand_name'])
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->whereHas('organization', $publicOrganization)
                ->latest('published_at')->take(6)->get(),
            'website' => $website,
            'propertyCount' => Property::query()->where('is_listed', true)->where('status', 'active')->whereHas('organization', $publicOrganization)->count(),
            'organizationCount' => Organization::query()->where('website_live', true)->count(),
            'propertyTypes' => Property::query()->where('is_listed', true)->where('status', 'active')->whereHas('organization', $publicOrganization)->distinct()->orderBy('type')->pluck('type'),
            'filters' => $filters,
            'searching' => $searching,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'footerLinks' => $website?->settings['footer_links'] ?? [
                ['label' => 'Properties', 'url' => '#properties'],
                ['label' => 'Resident experience', 'url' => '#experience'],
                ['label' => 'Journal', 'url' => '#journal'],
            ],
        ]);
    }

    public function page(string $slug): View
    {
        $website = Organization::query()->where('website_live', true)->orderBy('id')->firstOrFail();
        $page = WebsitePage::query()
            ->where('organization_id', $website->id)
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        return view('public.page', [
            'page' => $page,
            'website' => $website,
            'publicPages' => WebsitePage::query()
                ->where('organization_id', $website->id)
                ->where('status', 'published')
                ->orderBy('title')
                ->get(),
        ]);
    }

    public function manifest()
    {
        $organization = Brand::organization();
        $name = Brand::name($organization);

        return response()->json([
            'name' => $name.' — '.__('Property Management'),
            'short_name' => mb_strimwidth($name, 0, 24, ''),
            'description' => __('Rent, leases, repairs, community and property operations in one installable app.'),
            'id' => '/dashboard',
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#f5f7fa',
            'theme_color' => $organization?->primary_color ?? '#0064E6',
            'icons' => [
                ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
            'shortcuts' => [
                ['name' => __('Pay rent'), 'url' => '/invoices', 'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192']]],
                ['name' => __('Report a repair'), 'url' => '/repairs/create', 'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192']]],
                ['name' => __('My jobs'), 'url' => '/repairs', 'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192']]],
            ],
        ])->header('Content-Type', 'application/manifest+json')
            ->header('Cache-Control', 'no-cache, private');
    }

    public function offline(): View
    {
        return view('offline');
    }

    private function attributeNames(): array
    {
        return [
            'q' => __('property or location'),
            'start_date' => __('move-in date'),
            'end_date' => __('lease end date'),
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Region;
use App\Models\Village;
use App\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function regions(): JsonResponse
    {
        return response()->json(Region::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']));
    }

    public function children(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parent_type' => ['required', 'in:region,district,ward'],
            'parent_id' => ['required', 'integer', 'min:1'],
        ]);

        [$model, $parentKey] = match ($data['parent_type']) {
            'region' => [District::class, 'region_id'],
            'district' => [Ward::class, 'district_id'],
            'ward' => [Village::class, 'ward_id'],
        };

        return response()->json($model::query()
            ->where($parentKey, $data['parent_id'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']));
    }
}

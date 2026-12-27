<?php

use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::post('/v1/login', function (Request $request) {
    $credentials = $request->validate(['email' => 'required|email', 'password' => 'required']);
    if (! Auth::attempt($credentials)) {
        return response()->json(['message' => 'Invalid credentials'], 422);
    }
    $user = Auth::user();
    if (! $user->is_active) {
        Auth::logout();
        return response()->json(['message' => 'This account is inactive. Contact your workspace administrator.'], 403);
    }
    return response()->json([
        'token' => $user->createToken('smart-tenant-pwa')->plainTextToken,
        'user' => $user->only(['id', 'name', 'email', 'role', 'organization_id']),
    ]);
});

Route::middleware('auth:sanctum')->prefix('v1')->group(function () {
    Route::get('/me', fn (Request $request) => $request->user());
    Route::get('/dashboard', function (Request $request) {
        $user = $request->user();
        return response()->json([
            'role' => $user->role,
            'outstanding' => Invoice::where('tenant_id', $user->id)->where('status', '!=', 'paid')->get()->sum(fn ($i) => $i->balance()),
            'open_repairs' => MaintenanceRequest::where(function ($q) use ($user) {
                $q->where('tenant_id', $user->id)->orWhere('maintainer_id', $user->id);
            })->whereNot('status', 'completed')->count(),
        ]);
    });
    Route::get('/invoices', fn (Request $request) => Invoice::with('lease.unit.property')->where('tenant_id', $request->user()->id)->latest('issue_date')->paginate());
    Route::get('/repairs', function (Request $request) {
        $user = $request->user();
        return MaintenanceRequest::with('unit.property', 'maintainer')
            ->where(fn ($q) => $q->where('tenant_id', $user->id)->orWhere('maintainer_id', $user->id))
            ->latest()->paginate();
    });
});

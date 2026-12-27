<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Organization;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    protected function organizationId(): int
    {
        $user = Auth::user();

        return (int) ($user->role === 'super_admin' ? session('active_organization_id') : $user->organization_id);
    }

    protected function organization(): Organization
    {
        return Organization::findOrFail($this->organizationId());
    }

    protected function authorizeOrganization($model): void
    {
        abort_unless((int) $model->organization_id === $this->organizationId(), 404);
    }

    protected function authorizeModule(string $permission): void
    {
        abort_unless(Auth::user()->hasPermission($permission), 403, __('Your custom role does not include this permission.'));
    }

    protected function logActivity(string $action, string $description, $model = null, array $properties = []): void
    {
        ActivityLog::create([
            'organization_id' => $this->organizationId() ?: null,
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $model ? $model::class : null,
            'subject_id' => $model?->id,
            'description' => $description,
            'properties' => $properties,
            'ip_address' => request()->ip(),
        ]);
    }
}

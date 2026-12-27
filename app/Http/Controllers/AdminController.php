<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\MasterData;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\WebsiteContent;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function masterData(): View
    {
        $items = MasterData::with('parent')->where('organization_id', $this->organizationId())->orderBy('type')->orderBy('name')->get()->groupBy('type');

        return view('admin.master-data', ['groups' => $items, 'types' => $this->masterTypes(), 'parents' => MasterData::where('organization_id', $this->organizationId())->whereIn('type', ['region', 'district', 'ward'])->get()]);
    }

    public function storeMasterData(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys($this->masterTypes()))], 'name' => ['required', 'string', 'max:140'],
            'parent_id' => ['nullable', 'exists:master_data,id'], 'is_active' => ['nullable', 'boolean'],
        ]);
        if ($data['parent_id'] ?? null) abort_unless(MasterData::whereKey($data['parent_id'])->where('organization_id', $this->organizationId())->exists(), 404);
        $item = MasterData::create($data + ['organization_id' => $this->organizationId(), 'is_active' => $request->boolean('is_active', true)]);
        $this->logActivity('master_data.created', 'Added '.$item->name.' to '.$item->type, $item);

        return back()->with('success', __('Master data item added.'));
    }

    public function updateMasterData(Request $request, MasterData $item): RedirectResponse
    {
        $this->authorizeOrganization($item);
        $data = $request->validate(['name' => ['required', 'string', 'max:140'], 'is_active' => ['nullable', 'boolean']]);
        $item->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', __('Master data item updated.'));
    }

    public function destroyMasterData(MasterData $item): RedirectResponse
    {
        $this->authorizeOrganization($item); $item->delete();

        return back()->with('success', __('Master data item removed. Existing records keep their saved values.'));
    }

    public function users(): View
    {
        return view('admin.users', [
            'users' => User::with('customRole')->where('organization_id', $this->organizationId())->orderBy('name')->paginate(20),
            'roles' => Role::withCount('users')->where('organization_id', $this->organizationId())->orderBy('name')->get(),
            'permissions' => $this->permissions(),
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $this->validatedUser($request);
        $user = User::create($data + ['organization_id' => $this->organizationId(), 'password' => $data['password'] ?? Str::random(32), 'is_active' => true, 'email_verified_at' => now()]);
        if (empty($data['password'])) Password::sendResetLink(['email' => $user->email]);
        $this->logActivity('user.created', 'Created '.$user->role.' account for '.$user->name, $user);

        return back()->with('success', __('User account created.'));
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->organization_id === $this->organizationId(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'], 'phone' => ['nullable', 'string', 'max:50'],
            'role' => ['required', Rule::in(['staff', 'maintainer', 'landlord', 'tenant'])],
            'custom_role_id' => ['nullable', Rule::exists('roles', 'id')->where('organization_id', $this->organizationId())],
            'is_active' => ['nullable', 'boolean'],
        ]);
        abort_if($user->id === Auth::id() && ! $request->boolean('is_active'), 422, __('You cannot deactivate your own account.'));
        abort_if($user->role === 'owner' && $data['role'] !== 'staff', 422, __('The primary owner account cannot be reassigned here.'));
        if ($data['role'] !== 'staff') $data['custom_role_id'] = null;
        $data['is_active'] = $request->boolean('is_active'); $user->update($data);
        $this->logActivity('user.updated', 'Updated user '.$user->name, $user);

        return back()->with('success', __('User access updated.'));
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('organization_id', $this->organizationId())],
            'permissions' => ['nullable', 'array'], 'permissions.*' => [Rule::in(array_keys($this->permissions()))],
        ]);
        $role = Role::create($data + ['organization_id' => $this->organizationId(), 'permissions' => $data['permissions'] ?? []]);
        $this->logActivity('role.created', 'Created staff role '.$role->name, $role);

        return back()->with('success', __('Custom staff role created.'));
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $this->authorizeOrganization($role);
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('organization_id', $this->organizationId())->ignore($role->id)], 'permissions' => ['nullable', 'array'], 'permissions.*' => [Rule::in(array_keys($this->permissions()))]]);
        $role->update(['name' => $data['name'], 'permissions' => $data['permissions'] ?? []]);

        return back()->with('success', __('Role permissions updated.'));
    }

    public function activity(): View
    {
        return view('admin.activity', ['logs' => ActivityLog::with('user')->where('organization_id', $this->organizationId())->latest()->paginate(30)]);
    }

    public function website(): View
    {
        $orgId = $this->organizationId();

        return view('admin.website', [
            'pages' => WebsitePage::where('organization_id', $orgId)->latest()->get(),
            'posts' => WebsitePost::where('organization_id', $orgId)->latest()->get(),
            'contents' => WebsiteContent::where('organization_id', $orgId)->orderBy('sort_order')->get(),
        ]);
    }

    public function storePage(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'content' => ['required', 'string'], 'status' => ['required', 'in:draft,published']]);
        WebsitePage::create($data + ['organization_id' => $this->organizationId(), 'slug' => $this->uniqueSlug(WebsitePage::class, $data['title'])]);

        return back()->with('success', __('Website page saved.'));
    }

    public function updatePage(Request $request, WebsitePage $page): RedirectResponse
    {
        $this->authorizeOrganization($page); $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'content' => ['required', 'string'], 'status' => ['required', 'in:draft,published']]); $page->update($data);

        return back()->with('success', __('Website page updated.'));
    }

    public function storePost(Request $request): RedirectResponse
    {
        $data = $this->validatedPost($request);
        $data['image_path'] = $request->file('image')?->store('website/'.$this->organizationId(), 'public');
        WebsitePost::create($data + [
            'organization_id' => $this->organizationId(),
            'slug' => $this->uniqueSlug(WebsitePost::class, $data['title']),
            'published_at' => $data['status'] === 'published' ? ($data['published_at'] ?? now()) : null,
        ]);

        return back()->with('success', __('Journal post saved.'));
    }

    public function updatePost(Request $request, WebsitePost $post): RedirectResponse
    {
        $this->authorizeOrganization($post);
        $data = $this->validatedPost($request);
        $oldImage = $post->image_path;
        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('website/'.$this->organizationId(), 'public');
        }
        $data['published_at'] = $data['status'] === 'published' ? ($data['published_at'] ?? $post->published_at ?? now()) : null;
        $post->update($data);
        if (isset($data['image_path']) && $oldImage) Storage::disk('public')->delete($oldImage);

        return back()->with('success', __('Journal post updated.'));
    }

    public function destroyPost(WebsitePost $post): RedirectResponse
    {
        $this->authorizeOrganization($post);
        if ($post->image_path) Storage::disk('public')->delete($post->image_path);
        $post->delete();

        return back()->with('success', __('Journal post removed.'));
    }

    public function storeContent(Request $request): RedirectResponse
    {
        $data = $this->validatedContent($request);
        $data['image_path'] = $request->file('image')?->store('website/'.$this->organizationId(), 'public');
        WebsiteContent::create($data + [
            'organization_id' => $this->organizationId(),
            'is_active' => $request->boolean('is_active', true), 'settings' => [],
        ]);

        return back()->with('success', __('Website content block saved.'));
    }

    public function updateContent(Request $request, WebsiteContent $content): RedirectResponse
    {
        $this->authorizeOrganization($content);
        $data = $this->validatedContent($request);
        $oldImage = $content->image_path;
        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('website/'.$this->organizationId(), 'public');
        }
        $content->update([...$data, 'is_active' => $request->boolean('is_active')]);
        if (isset($data['image_path']) && $oldImage) Storage::disk('public')->delete($oldImage);

        return back()->with('success', __('Website content block updated.'));
    }

    public function destroyContent(WebsiteContent $content): RedirectResponse
    {
        $this->authorizeOrganization($content);
        if ($content->image_path) Storage::disk('public')->delete($content->image_path);
        $content->delete();

        return back()->with('success', __('Website content block removed.'));
    }

    public function openWorkspace(Organization $organization): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'super_admin', 403); session(['active_organization_id' => $organization->id]);

        return redirect()->route('dashboard')->with('success', __('Opened ').$organization->name.' workspace.');
    }

    public function exitWorkspace(): RedirectResponse
    {
        session()->forget('active_organization_id');

        return redirect()->route('dashboard')->with('success', __('Returned to platform administration.'));
    }

    private function validatedPost(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'], 'title_sw' => ['nullable', 'string', 'max:180'],
            'excerpt' => ['nullable', 'string', 'max:1000'], 'excerpt_sw' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string'], 'body_sw' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,published'], 'published_at' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'max:8192'],
        ]);
        unset($data['image']);

        return $data;
    }

    private function validatedContent(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'in:banner,home_section,journal_heading'],
            'title' => ['required', 'string', 'max:180'], 'title_sw' => ['nullable', 'string', 'max:180'],
            'body' => ['nullable', 'string', 'max:5000'], 'body_sw' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'], 'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:8192'],
        ]);
        unset($data['image']);

        return $data;
    }

    private function validatedUser(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'], 'email' => ['required', 'email', 'unique:users,email'], 'phone' => ['nullable', 'string', 'max:50'],
            'role' => ['required', Rule::in(['staff', 'maintainer', 'landlord'])], 'custom_role_id' => ['nullable', Rule::exists('roles', 'id')->where('organization_id', $this->organizationId())], 'password' => ['nullable', 'string', 'min:8'],
        ]);
        if ($data['role'] !== 'staff') $data['custom_role_id'] = null;

        return $data;
    }

    private function uniqueSlug(string $model, string $title): string
    {
        $base = Str::slug($title); $slug = $base; $count = 2;
        while ($model::where('organization_id', $this->organizationId())->where('slug', $slug)->exists()) $slug = $base.'-'.$count++;

        return $slug;
    }

    private function masterTypes(): array
    {
        return ['property_type' => 'Property types', 'amenity' => 'Amenities', 'advantage' => 'Advantages', 'region' => 'Regions', 'district' => 'Districts', 'ward' => 'Wards', 'village' => 'Villages', 'rent_type' => 'Rent types', 'document_requirement' => 'Document requirements', 'expense_category' => 'Expense categories'];
    }

    private function permissions(): array
    {
        return ['properties' => 'Properties', 'units' => 'Units', 'tenants' => 'Tenants', 'leasing' => 'Leasing', 'finance' => 'Finance', 'maintenance' => 'Maintenance', 'communication' => 'Communication', 'reports' => 'Reports', 'administration' => 'Administration'];
    }
}

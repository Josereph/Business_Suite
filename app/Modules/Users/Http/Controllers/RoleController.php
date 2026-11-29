<?php

namespace App\Modules\Users\Http\Controllers;

use App\Core\Authorization\Models\Role;
use App\Core\Authorization\PermissionCatalog;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Users\Services\AccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(
        private readonly AccessService $access,
        private readonly PermissionCatalog $catalog,
    ) {}

    public function index(): View
    {
        $roles = Role::query()->withCount(['permissions', 'memberships'])->orderByDesc('is_owner')->orderBy('name')->get();

        return view('roles.index', compact('roles'));
    }

    public function create(): View
    {
        return view('roles.form', ['role' => new Role, 'selected' => [], 'groups' => $this->groups()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = $this->access->createRole($data['name'], $data['description'] ?? null, $data['permissions'] ?? []);

        return redirect()->route('roles.edit', $role)->with('status', 'Rol creado.');
    }

    public function edit(Role $role): View
    {
        return view('roles.form', [
            'role' => $role,
            'selected' => $role->permissions()->pluck('code')->all(),
            'groups' => $this->groups(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $this->validated($request, $role);
        $this->access->updateRole($role, $data['name'], $data['description'] ?? null, $data['permissions'] ?? []);

        return redirect()->route('roles.edit', $role)->with('status', 'Rol actualizado.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->access->deleteRole($role);

        return redirect()->route('roles.index')->with('status', 'Rol eliminado.');
    }

    /** @return array{name: string, description?: string|null, permissions?: list<string>} */
    private function validated(Request $request, ?Role $role = null): array
    {
        /** @var array{name: string, description?: string|null, permissions?: list<string>} */
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')
                ->where('company_id', app(CompanyContext::class)->companyId())
                ->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys($this->catalog->all()))],
        ], ['name.unique' => 'Ya existe un rol con ese nombre.']);
    }

    /** @return array<string, array<string, string>> módulo => [código => descripción] */
    private function groups(): array
    {
        $groups = [];

        foreach ($this->catalog->all() as $code => [$module, $description]) {
            $groups[$module][$code] = $description;
        }

        return $groups;
    }
}

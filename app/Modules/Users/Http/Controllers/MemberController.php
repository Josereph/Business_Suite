<?php

namespace App\Modules\Users\Http\Controllers;

use App\Core\Authorization\Models\Role;
use App\Core\Authorization\PermissionResolver;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Membership;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Users\Models\Invitation;
use App\Modules\Users\Services\AccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __construct(private readonly AccessService $access) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = in_array($request->query('status'), [Membership::STATUS_ACTIVE, Membership::STATUS_SUSPENDED], true)
            ? (string) $request->query('status') : null;

        $members = Membership::query()
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('users.name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('users.email', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($status !== null, fn ($q) => $q->where('memberships.status', $status))
            ->orderBy('users.name')
            ->select('memberships.*')
            ->with(['user', 'roles', 'branches'])
            ->paginate(25)->withQueryString();

        $invitations = Invitation::query()->whereNull('accepted_at')->whereNull('revoked_at')
            ->where('expires_at', '>', now())->with(['role', 'invitedBy'])->latest('id')->get();

        return view('users.index', [
            'members' => $members,
            'invitations' => $invitations,
            'roles' => Role::query()->orderBy('name')->get(),
            'branches' => Branch::query()->where('status', Branch::ACTIVE)->orderBy('code')->get(),
            'search' => $search,
            'status' => $status,
            'seats' => $this->access->seatsInUse(),
        ]);
    }

    public function edit(Membership $member, PermissionResolver $permissions): View
    {
        $member->load(['user', 'roles', 'branches']);

        return view('users.edit', [
            'member' => $member,
            'roles' => Role::query()->orderBy('name')->get(),
            'branches' => Branch::query()->where('status', Branch::ACTIVE)->orderBy('code')->get(),
            'effective' => $permissions->permissionsOf($member),
        ]);
    }

    public function update(Request $request, Membership $member): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'ulid'],
            'all_branches' => ['boolean'],
            'branches' => ['array'],
            'branches.*' => ['integer'],
        ]);

        // Los roles llegan por su ULID público y se resuelven dentro de la empresa del contexto.
        $ulids = array_values(array_unique(array_map('strval', $data['roles'])));
        $roleIds = array_values(Role::query()->whereIn('ulid', $ulids)->pluck('id')->map(fn ($id): int => (int) $id)->all());

        if (count($roleIds) !== count($ulids)) {
            throw new UserFacingException('Selecciona al menos un rol válido.');
        }

        $this->access->updateMembership(
            $member,
            $roleIds,
            $request->boolean('all_branches'),
            array_map('intval', $data['branches'] ?? []),
        );

        return redirect()->route('users.edit', $member)->with('status', 'Accesos actualizados.');
    }

    public function suspend(Request $request, Membership $member): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->access->suspend($member, $data['reason']);

        return redirect()->route('users.index')->with('status', 'Usuario suspendido. Sus sesiones se cerraron.');
    }

    public function reactivate(Membership $member, CompanyContext $context): RedirectResponse
    {
        $this->access->reactivate($member);

        return redirect()->route('users.edit', $member)->with('status', 'Usuario reactivado.');
    }
}

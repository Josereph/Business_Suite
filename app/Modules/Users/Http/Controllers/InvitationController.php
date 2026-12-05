<?php

namespace App\Modules\Users\Http\Controllers;

use App\Core\Authorization\Models\Role;
use App\Http\Controllers\Controller;
use App\Modules\Users\Models\Invitation;
use App\Modules\Users\Services\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvitationController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:191'],
            'role' => ['required', 'string', 'ulid'],
            'all_branches' => ['boolean'],
            'branches' => ['array'],
            'branches.*' => ['integer'],
        ]);

        // El rol se resuelve por su ULID dentro de la empresa del contexto: uno ajeno da 404.
        $role = Role::query()->where('ulid', (string) $data['role'])->firstOrFail();

        $invitation = $this->invitations->invite(
            $data['email'],
            $role,
            $request->boolean('all_branches'),
            array_map('intval', $data['branches'] ?? []),
        );

        return redirect()->route('users.index')->with('status', "Invitación enviada a {$invitation->email}.");
    }

    public function destroy(Invitation $invitation): RedirectResponse
    {
        $this->invitations->revoke($invitation);

        return redirect()->route('users.index')->with('status', 'Invitación revocada.');
    }
}

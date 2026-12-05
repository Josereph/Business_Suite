<?php

namespace Tests\Feature\Authorization;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Frente A — los roles se identifican por su ULID público en URL y formularios;
 * el id numérico interno no se expone ni se acepta.
 */
class RoleUlidTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_every_role_has_a_unique_ulid(): void
    {
        [, $company] = $this->createCompany();

        $ulids = DB::table('roles')->where('company_id', $company->id)->pluck('ulid');
        $this->assertCount(10, $ulids);
        $this->assertCount(10, $ulids->unique());
        foreach ($ulids as $ulid) {
            $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/i', (string) $ulid);
        }
    }

    public function test_role_urls_use_the_ulid_and_reject_the_numeric_id(): void
    {
        [$owner, $company] = $this->createCompany();
        $role = $this->inCompany($company, fn () => Role::query()->where('template_code', 'seller')->firstOrFail());

        $this->assertStringEndsWith('/roles/'.$role->ulid, route('roles.edit', $role));
        $this->actingInCompany($owner, $company)->get(route('roles.edit', $role))->assertOk();
        $this->actingInCompany($owner, $company)->get(route('roles.edit', ['role' => $role->id]))->assertNotFound();
        $this->actingInCompany($owner, $company)->put(route('roles.update', ['role' => $role->id]), ['name' => 'X', 'permissions' => []])->assertNotFound();

        $this->actingInCompany($owner, $company)->get(route('roles.index'))
            ->assertOk()
            ->assertSee(route('roles.edit', $role), false)
            ->assertDontSee('/roles/'.$role->id.'"', false);
    }

    public function test_user_and_invitation_forms_send_role_ulids(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $cashier = $this->addMember($company, 'cashier');
        [$member, $seller] = $this->inCompany($company, fn () => [
            Membership::query()->where('user_id', $cashier->id)->firstOrFail(),
            Role::query()->where('template_code', 'seller')->firstOrFail(),
        ]);

        $this->actingInCompany($owner, $company)->get(route('users.edit', $member))
            ->assertOk()
            ->assertSee('value="'.$seller->ulid.'"', false)
            ->assertDontSee('name="roles[]" value="'.$seller->id.'"', false);

        $this->actingInCompany($owner, $company)->get(route('users.index'))
            ->assertOk()
            ->assertSee('<option value="'.$seller->ulid.'"', false)
            ->assertDontSee('<option value="'.$seller->id.'"', false);

        // El id numérico ya no se acepta en los formularios.
        $this->actingInCompany($owner, $company)
            ->post(route('invitations.store'), ['email' => 'nuevo@example.test', 'role' => $seller->id, 'all_branches' => 1])
            ->assertSessionHasErrors('role');
        $this->actingInCompany($owner, $company)
            ->put(route('users.update', $member), ['roles' => [$seller->id], 'all_branches' => 1])
            ->assertSessionHasErrors('roles.0');

        // Con el ULID, sí.
        $this->actingInCompany($owner, $company)
            ->post(route('invitations.store'), ['email' => 'nuevo@example.test', 'role' => $seller->ulid, 'all_branches' => 1])
            ->assertSessionHas('status');
        $this->actingInCompany($owner, $company)
            ->put(route('users.update', $member), ['roles' => [$seller->ulid], 'all_branches' => 1])
            ->assertSessionHas('status');

        $this->assertSame([$seller->id], DB::table('membership_roles')->where('membership_id', $member->id)->pluck('role_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame($seller->id, (int) DB::table('invitations')->where('email', 'nuevo@example.test')->value('role_id'));
    }
}

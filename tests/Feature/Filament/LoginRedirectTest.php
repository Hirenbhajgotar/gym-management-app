<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Filament\Admin\Pages\Dashboard as AdminDashboard;
use App\Filament\Staff\Pages\Dashboard as StaffDashboard;
use App\Http\Responses\Auth\DashboardLoginResponse;
use App\Models\Gym;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LoginResponse as LoginResponseContract;
use Filament\Pages\Auth\Login as FilamentLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class LoginRedirectTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_login_response_is_bound_to_dashboard_response(): void
    {
        $this->assertInstanceOf(
            DashboardLoginResponse::class,
            app(LoginResponseContract::class)
        );
    }

    public function test_admin_login_redirects_to_admin_dashboard(): void
    {
        [$gym, $user] = $this->makeTenantUser(DefaultRole::GYM_OWNER);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym, true);
        Auth::guard('web')->login($user);

        $response = app(LoginResponseContract::class)->toResponse(request());

        $this->assertRedirectedTo(AdminDashboard::getUrl(tenant: $gym), $response);
        $this->assertStringEndsWith('/' . $gym->slug, $this->targetUrl($response));
    }

    public function test_staff_login_redirects_to_staff_dashboard(): void
    {
        [$gym, $user] = $this->makeTenantUser(DefaultRole::MANAGER);

        Filament::setCurrentPanel(Filament::getPanel('staff'));
        Filament::setTenant($gym, true);
        Auth::guard('web')->login($user);

        $this->assertRedirectedTo(
            StaffDashboard::getUrl(tenant: $gym),
            app(LoginResponseContract::class)->toResponse(request())
        );
    }

    public function test_admin_panel_falls_back_for_dashboard_ineligible_role(): void
    {
        [$gym, $user] = $this->makeTenantUser(DefaultRole::MANAGER);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym, true);
        Auth::guard('web')->login($user);
        setPermissionsTeamId($gym->id);

        $response = app(LoginResponseContract::class)->toResponse(request());

        $this->assertRedirectedTo(Filament::getUrl() ?? '', $response);
        $this->assertStringNotContainsString('/dashboard', $this->targetUrl($response));
    }

    public function test_intended_url_takes_precedence_over_dashboard(): void
    {
        [$gym, $user] = $this->makeTenantUser(DefaultRole::GYM_OWNER);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym, true);
        Auth::guard('web')->login($user);

        $intended = AdminDashboard::getUrl(tenant: $gym) . '?foo=bar';
        session()->put('url.intended', $intended);

        $this->assertRedirectedTo(
            $intended,
            app(LoginResponseContract::class)->toResponse(request())
        );
    }

    public function test_livewire_admin_login_redirects_to_dashboard(): void
    {
        [$gym, $user] = $this->makeTenantUser(DefaultRole::GYM_OWNER, 'password');

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(FilamentLogin::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertRedirect(AdminDashboard::getUrl(tenant: $gym));
    }

    public function test_livewire_staff_login_redirects_to_dashboard(): void
    {
        [$gym, $user] = $this->makeTenantUser(DefaultRole::MANAGER, 'password');

        Filament::setCurrentPanel(Filament::getPanel('staff'));

        Livewire::test(FilamentLogin::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertRedirect(StaffDashboard::getUrl(tenant: $gym));
    }

    public function test_unknown_panel_keeps_filament_default_url(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        $this->assertRedirectedTo(
            Filament::getUrl() ?? url('super-admin'),
            app(LoginResponseContract::class)->toResponse(request())
        );
    }

    /**
     * @return array{Gym, User}
     */
    private function makeTenantUser(DefaultRole $role, ?string $password = null): array
    {
        $gym = Gym::factory()->create();
        $user = User::factory()->create([
            'email' => fake()->unique()->safeEmail(),
            ...($password !== null ? ['password' => Hash::make($password)] : []),
        ]);

        $gym->users()->attach($user, ['role' => $role->value, 'active' => true]);

        Role::firstOrCreate([
            'name' => $role->value,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);

        setPermissionsTeamId($gym->id);
        $user->assignRole($role->value);
        $user->unsetRelation('roles');

        return [$gym, $user];
    }

    private function assertRedirectedTo(string $expected, RedirectResponse|Redirector $response): void
    {
        $this->assertSame($expected, $this->targetUrl($response));
    }

    private function targetUrl(RedirectResponse|Redirector $response): string
    {
        /** @var RedirectResponse $response */
        return $response->getTargetUrl();
    }

    protected function tearDown(): void
    {
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        parent::tearDown();
    }
}

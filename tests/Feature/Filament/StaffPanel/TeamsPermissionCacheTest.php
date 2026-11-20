<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\StaffPanel;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;

class TeamsPermissionCacheTest extends StaffPanelTestCase
{
    #[Test]
    public function test_second_tenant_request_reuses_the_cached_permission_set(): void
    {
        $this->grantPermission($this->managerUser, 'view_any_gym_member');
        $this->actAsManager();

        $this->get($this->getStaffUrl('gym-members'))
            ->assertSuccessful();

        /** @var PermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $gymKey = 'spatie.permission.cache.gym.' . $this->testGym->id;

        $this->assertNotNull(
            $registrar->getCacheStore()->get($gymKey),
            'The first request must populate the per-gym cache key.'
        );

        $permissionQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$permissionQueries): void {
            if (str_contains($query->sql, 'from `permissions`')) {
                $permissionQueries[] = $query->sql;
            }
        });

        $this->get($this->getStaffUrl('gym-members'))
            ->assertSuccessful();

        $this->assertSame([], $permissionQueries, 'A warm cache must not re-query the permissions table.');
        $this->assertNotNull(
            $registrar->getCacheStore()->get($gymKey),
            'TeamsPermission must not forget the per-gym cache key on a request.'
        );
    }
}

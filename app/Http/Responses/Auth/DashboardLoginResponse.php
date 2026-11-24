<?php

declare(strict_types=1);

namespace App\Http\Responses\Auth;

use App\Filament\Admin\Pages\Dashboard as AdminDashboard;
use App\Filament\Staff\Pages\Dashboard as StaffDashboard;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class DashboardLoginResponse implements LoginResponse
{
    /**
     * Send the user to their intended page, falling back to the panel dashboard.
     */
    public function toResponse($request): RedirectResponse|Redirector
    {
        return redirect()->intended($this->getDashboardUrl());
    }

    private function getDashboardUrl(): string
    {
        $panel = Filament::getCurrentPanel();

        $dashboard = match ($panel?->getId()) {
            'admin' => AdminDashboard::class,
            'staff' => StaffDashboard::class,
            default => null,
        };

        if ($dashboard === null) {
            return $this->getFallbackUrl();
        }

        $tenant = Filament::getTenant();

        if ($tenant === null && $panel?->hasTenancy()) {
            $user = Filament::auth()->user();

            if ($user !== null) {
                $tenant = Filament::getUserDefaultTenant($user);
            }
        }

        if ($tenant === null) {
            return $this->getFallbackUrl();
        }

        if (! $this->canAccessDashboard($dashboard, $tenant)) {
            return $this->getFallbackUrl();
        }

        return $dashboard::getUrl(tenant: $tenant);
    }

    /**
     * Role checks are tenant-scoped, so set the gym context before asking the
     * dashboard whether this user may view it. The prior context is restored.
     */
    private function canAccessDashboard(string $dashboard, Model $tenant): bool
    {
        $tenantId = $tenant->getKey();

        if (! is_int($tenantId) && ! is_string($tenantId)) {
            return false;
        }

        $previousTeamId = getPermissionsTeamId();
        $user = Filament::auth()->user();

        try {
            setPermissionsTeamId($tenantId);
            $user?->unsetRelation('roles');

            return (bool) $dashboard::canAccess();
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user?->unsetRelation('roles');
        }
    }

    private function getFallbackUrl(): string
    {
        return Filament::getUrl() ?? url(Filament::getCurrentPanel()?->getPath() ?? '');
    }
}

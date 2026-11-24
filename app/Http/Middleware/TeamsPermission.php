<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Gym;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class TeamsPermission
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Filament::getTenant() || Session::has('permission_team_id')) {
            $tenantId = Filament::getTenant()?->id ?? Session::get('permission_team_id');

            $this->setTeamId($tenantId);
        } else {
            $tenant = null;

            // Check if we have a tenant parameter in the route
            if ($request->route() && $request->route()->parameter('tenant')) {
                $tenantModel = resolve(config('filament.tenant_model', Gym::class));
                $tenant = $tenantModel::where('slug', $request->route()->parameter('tenant'))->first();
            }

            $this->setTeamId($tenant?->id);
        }

        return $next($request);
    }

    private function setTeamId($tenantId = null): void
    {
        $user = Auth::user();

        if ($tenantId) {
            Session::put('permission_team_id', $tenantId);

            // Switching the team id switches the per-gym cache key. The cache
            // itself must survive: flushing it here would rebuild the whole
            // permission map from the database on every request.
            setPermissionsTeamId($tenantId);

            if ($user) {
                // HasRoles::roles() filters by the current team id at query
                // time, so dropping the stale relation is enough — it is
                // reloaded lazily only if a role check actually happens.
                $user->unsetRelation('roles');
            }
        }
    }
}

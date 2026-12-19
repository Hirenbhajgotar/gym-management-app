<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DefaultRole;
use App\Models\Gym;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Resolves the panel-agnostic link stored on WhatsApp state-change notices.
 *
 * One neutral URL is stored on the notification record. When it is opened,
 * the reader's destination is chosen from their active role at that gym:
 * elevated roles land on the admin panel's WhatsApp dashboard, while staff
 * roles land on the staff panel dashboard. The same record therefore works
 * from either panel without hardcoding a panel-specific link at send time.
 */
final class WhatsAppStateNotificationController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $slug = $request->string('tenant')->toString();
        $gym = $slug !== '' ? Gym::query()->where('slug', $slug)->first() : null;
        $user = $request->user();
        $membership = $gym instanceof Gym && $user !== null
            ? $user->gyms()->whereKey($gym->id)->first()
            : null;

        if (! $gym instanceof Gym || $membership === null || ! (bool) ($membership->pivot->active ?? false)) {
            return redirect()->route('home');
        }

        $role = (string) ($membership->pivot->role ?? '');

        if (in_array($role, DefaultRole::elevatedRoleValues(), true)) {
            return redirect()->route('filament.admin.pages.whatsapp-dashboard', ['tenant' => $gym->slug]);
        }

        return redirect()->route('filament.staff.pages.dashboard', ['tenant' => $gym->slug]);
    }
}

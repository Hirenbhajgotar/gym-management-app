<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Gym;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Resolves the panel-agnostic link stored on WhatsApp state-change notices.
 *
 * The notification record holds one neutral URL; the reader's panel is chosen
 * when the link is opened, so the same record works in the admin panel and the
 * staff panel without duplicating notifications or hardcoding either panel.
 */
final class WhatsAppStateNotificationController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $slug = $request->string('tenant')->toString();
        $gym = $slug !== '' ? Gym::query()->where('slug', $slug)->first() : null;

        if (! $gym instanceof Gym || ! $request->user()?->gyms()->whereKey($gym->id)->exists()) {
            return redirect()->route('home');
        }

        return redirect()->route('filament.staff.pages.dashboard', ['tenant' => $gym->slug]);
    }
}

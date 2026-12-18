<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Single definition of whether a notification type's matching Gym template
 * exists for a gym and whether WhatsApp may dispatch through it.
 *
 * Setting availability only requires a non-deleted, gym-owned, non-Default
 * template whose name equals the notification type key, regardless of status.
 * WhatsApp delivery additionally requires APPROVED status, the active flag and
 * a non-empty identifier for the gym's configured provider.
 *
 * The same reason functions drive both the Settings page hints and the
 * send-time gate, so the two cannot disagree about why a notification is
 * unavailable.
 */
final class NotificationTemplateAvailability
{
    public static function exists(int $gymId, NotificationType|string $type): bool
    {
        return self::gymTemplateQuery($gymId, self::typeName($type))->exists();
    }

    public static function canDeliverViaWhatsApp(int $gymId, NotificationType|string $type): bool
    {
        return self::whatsAppUnavailableReason($gymId, $type) === null;
    }

    /**
     * Why the matching Gym template is unavailable for the setting, or null
     * when any non-deleted template with the matching name exists.
     */
    public static function unavailableReason(int $gymId, NotificationType|string $type): ?string
    {
        if (self::exists($gymId, $type)) {
            return null;
        }

        $name = self::typeName($type);

        return "No Gym template named \"{$name}\" exists for this gym. Create one on the Templates page to enable this notification.";
    }

    /**
     * Why WhatsApp delivery cannot use the matching Gym template, or null when
     * it is approved, active and carries the configured provider identifier.
     */
    public static function whatsAppUnavailableReason(int $gymId, NotificationType|string $type): ?string
    {
        $availabilityFailure = self::unavailableReason($gymId, $type);

        if ($availabilityFailure !== null) {
            return $availabilityFailure;
        }

        $name = self::typeName($type);
        $templates = self::gymTemplateQuery($gymId, $name)->orderByDesc('id')->get();

        if (self::deliverableTemplateExists($templates, $gymId)) {
            return null;
        }

        $approvedTemplate = $templates->first(
            static fn (WhatsAppTemplate $template): bool => $template->status === WhatsAppTemplateStatusEnum::APPROVED
        );
        $template = $approvedTemplate ?? $templates->first();

        if ($template === null) {
            return (string) self::unavailableReason($gymId, $name);
        }

        if ($template->status !== WhatsAppTemplateStatusEnum::APPROVED) {
            return "WhatsApp delivery waits for Meta approval of the \"{$name}\" Gym template.";
        }

        if ($template->is_active === false) {
            return "WhatsApp delivery is blocked because the \"{$name}\" Gym template is inactive.";
        }

        $identifier = self::identifierColumn($gymId);
        $label = self::identifierLabel($identifier);

        return "WhatsApp delivery is blocked because the \"{$name}\" Gym template has no {$label}. Sync or attach it on the Templates page.";
    }

    /**
     * The dispatchable template for WhatsApp delivery, or null when none
     * satisfies approval, active and provider identifier requirements.
     */
    public static function resolveDeliverable(int $gymId, NotificationType|string $type): ?WhatsAppTemplate
    {
        $identifier = self::identifierColumn($gymId);

        return self::gymTemplateQuery($gymId, self::typeName($type))
            ->where('status', WhatsAppTemplateStatusEnum::APPROVED->value)
            ->where(function (Builder $query): void {
                $query->where('is_active', true)
                    ->orWhereNull('is_active');
            })
            ->whereNotNull($identifier)
            ->where($identifier, '!=', '')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return Builder<WhatsAppTemplate>
     */
    private static function gymTemplateQuery(int $gymId, string $name): Builder
    {
        return WhatsAppTemplate::query()
            ->withoutGlobalScopesExcept([SoftDeletingScope::class])
            ->where('gym_id', $gymId)
            ->where('name', $name)
            ->where(function (Builder $query): void {
                $query->where('is_default', false)
                    ->orWhereNull('is_default');
            });
    }

    /**
     * @param  Collection<int, WhatsAppTemplate>  $templates
     */
    private static function deliverableTemplateExists(Collection $templates, int $gymId): bool
    {
        $identifier = self::identifierColumn($gymId);

        return $templates->contains(
            static function (WhatsAppTemplate $template) use ($identifier): bool {
                if ($template->status !== WhatsAppTemplateStatusEnum::APPROVED || $template->is_active === false) {
                    return false;
                }

                $value = $template->{$identifier};

                return is_string($value) && trim($value) !== '';
            }
        );
    }

    private static function identifierColumn(int $gymId): string
    {
        return WhatsAppProviderFactory::getProviderForGym($gymId) === WhatsAppProviderFactory::PROVIDER_TWILIO
            ? 'twilio_template_sid'
            : 'meta_template_id';
    }

    private static function identifierLabel(string $identifier): string
    {
        return $identifier === 'twilio_template_sid'
            ? 'Twilio content SID'
            : 'Meta template ID';
    }

    private static function typeName(NotificationType|string $type): string
    {
        return $type instanceof NotificationType ? $type->value : $type;
    }
}

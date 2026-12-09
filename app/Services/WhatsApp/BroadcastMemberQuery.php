<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\GymMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class BroadcastMemberQuery
{
    /**
     * Build the authoritative Audience filter query for a gym.
     *
     * Values inside one filter are combined with OR, while different filters
     * are combined with AND. Scalar values remain supported for callers that
     * still pass a single value. A `member_ids` filter narrows the audience to
     * the selected members for Selected members mode, while `member_id`
     * remains supported for single-id callers. Eligibility (marketing consent,
     * not archived), the gym scope and a non-empty phone are always applied,
     * including when member ids are supplied directly.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<GymMember>
     */
    public static function build(int $gymId, array $filters): Builder
    {
        $query = GymMember::query()
            ->whatsappMarketingAllowed()
            ->where('gym_id', $gymId)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderBy('id');

        $memberIds = array_map(
            static fn (mixed $value): int => is_scalar($value) ? (int) $value : 0,
            self::normalizeValues($filters['member_ids'] ?? null),
        );

        if ($memberIds !== []) {
            $query->whereIn('id', $memberIds);
        }

        $memberId = $filters['member_id'] ?? null;

        if (filled($memberId) && is_scalar($memberId)) {
            $query->where('id', (int) $memberId);
        }

        /** @var array<int, string> $suppliedMembershipTypes */
        $suppliedMembershipTypes = array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            self::normalizeValues($filters['membership_type'] ?? null),
        );
        $membershipTypes = array_values(array_intersect($suppliedMembershipTypes, ['active', 'inactive']));

        if ($suppliedMembershipTypes !== [] && $membershipTypes === []) {
            // Values were supplied but none are recognised; do not widen the
            // audience by silently dropping the constraint.
            $query->whereRaw('1 = 0');
        } elseif ($membershipTypes !== []) {
            $query->where(function (Builder $query) use ($membershipTypes): void {
                foreach ($membershipTypes as $membershipType) {
                    $query->orWhere(function (Builder $nested) use ($membershipType): void {
                        if ($membershipType === 'active') {
                            $nested->membershipActive();
                        }

                        if ($membershipType === 'inactive') {
                            $nested->membershipExpired();
                        }
                    });
                }
            });
        }

        /** @var array<string, string> $filterColumns */
        $filterColumns = [
            'plans' => 'gym_membership_plan_id',
            'trainers' => 'trainer_id',
            'payment_status' => 'payment_status',
        ];

        foreach ($filterColumns as $filterKey => $column) {
            $values = self::normalizeValues($filters[$filterKey] ?? null);

            if ($values !== []) {
                $query->whereIn($column, $values);
            }
        }

        return $query;
    }

    /**
     * @return array<int, mixed>
     */
    private static function normalizeValues(mixed $value): array
    {
        return array_values(array_filter(Arr::wrap($value), fn (mixed $item): bool => filled($item)));
    }
}

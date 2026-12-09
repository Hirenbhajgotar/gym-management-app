<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymMember;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Services\WhatsApp\BroadcastMemberQuery;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(BroadcastMemberQuery::class)]
final class WhatsAppBroadcastMemberQueryTest extends WhatsAppSetupTestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createMember(Gym $gym, array $attributes = []): GymMember
    {
        return GymMember::factory()->create(array_merge([
            'gym_id' => $gym->id,
            'membership_start' => now()->subDay(),
            'membership_end' => now()->addMonth(),
            'allow_whatsapp_marketing' => true,
            'is_archived' => false,
            'phone' => fake()->unique()->phoneNumber(),
            'payment_status' => 'pending',
        ], $attributes));
    }

    /**
     * @param  array<int, int>  $expected
     * @param  Collection<int, GymMember>  $actual
     */
    private function assertSameMemberIds(array $expected, Collection $actual): void
    {
        $expectedIds = $expected;
        $actualIds = $actual->pluck('id')->all();
        sort($expectedIds);
        sort($actualIds);

        self::assertSame($expectedIds, $actualIds);
    }

    #[Test]
    public function it_combines_multiple_values_with_or_in_a_field_and_and_across_fields(): void
    {
        $gym = Gym::factory()->create();
        $planA = MembershipPlan::factory()->create(['gym_id' => $gym->id]);
        $planB = MembershipPlan::factory()->create(['gym_id' => $gym->id]);
        $planC = MembershipPlan::factory()->create(['gym_id' => $gym->id]);
        $trainerA = Trainer::factory()->create(['gym_id' => $gym->id]);
        $trainerB = Trainer::factory()->create(['gym_id' => $gym->id]);

        $planATrainerA = $this->createMember($gym, [
            'gym_membership_plan_id' => $planA->id,
            'trainer_id' => $trainerA->id,
        ]);
        $planBTrainerA = $this->createMember($gym, [
            'gym_membership_plan_id' => $planB->id,
            'trainer_id' => $trainerA->id,
        ]);
        $planCTrainerA = $this->createMember($gym, [
            'gym_membership_plan_id' => $planC->id,
            'trainer_id' => $trainerA->id,
        ]);
        $planATrainerB = $this->createMember($gym, [
            'gym_membership_plan_id' => $planA->id,
            'trainer_id' => $trainerB->id,
        ]);

        $this->assertSameMemberIds(
            [$planATrainerA->id, $planBTrainerA->id, $planATrainerB->id],
            BroadcastMemberQuery::build($gym->id, ['plans' => [$planA->id, $planB->id]])->get(),
        );

        $this->assertSameMemberIds(
            [$planATrainerA->id, $planBTrainerA->id],
            BroadcastMemberQuery::build($gym->id, [
                'plans' => [$planA->id, $planB->id],
                'trainers' => [$trainerA->id],
            ])->get(),
        );

        $this->assertSameMemberIds(
            [$planATrainerA->id, $planATrainerB->id],
            BroadcastMemberQuery::build($gym->id, ['plans' => $planA->id])->get(),
        );

        $this->assertSameMemberIds(
            [$planATrainerA->id, $planBTrainerA->id, $planCTrainerA->id],
            BroadcastMemberQuery::build($gym->id, ['trainers' => $trainerA->id])->get(),
        );
    }

    #[Test]
    public function it_combines_multiple_membership_validity_and_payment_status_values(): void
    {
        $gym = Gym::factory()->create();

        $activePending = $this->createMember($gym, [
            'membership_end' => now()->addMonth(),
            'payment_status' => 'pending',
        ]);
        $expiredCompleted = $this->createMember($gym, [
            'membership_end' => now()->subDay(),
            'payment_status' => 'completed',
        ]);
        $activeFailed = $this->createMember($gym, [
            'membership_end' => now()->addMonth(),
            'payment_status' => 'failed',
        ]);
        $expiredFailed = $this->createMember($gym, [
            'membership_end' => now()->subDay(),
            'payment_status' => 'failed',
        ]);

        $this->assertSameMemberIds(
            [$activePending->id, $expiredCompleted->id],
            BroadcastMemberQuery::build($gym->id, [
                'membership_type' => ['active', 'inactive'],
                'payment_status' => ['pending', 'completed'],
            ])->get(),
        );

        $this->assertSameMemberIds(
            [$expiredCompleted->id, $expiredFailed->id],
            BroadcastMemberQuery::build($gym->id, ['membership_type' => 'inactive'])->get(),
        );

        $this->assertSameMemberIds(
            [$expiredCompleted->id, $activeFailed->id, $expiredFailed->id],
            BroadcastMemberQuery::build($gym->id, ['payment_status' => ['completed', 'failed']])->get(),
        );
    }

    #[Test]
    public function it_always_requires_marketing_consent_and_a_phone_number(): void
    {
        $gym = Gym::factory()->create();
        $plan = MembershipPlan::factory()->create(['gym_id' => $gym->id]);

        $eligible = $this->createMember($gym, ['gym_membership_plan_id' => $plan->id]);
        $this->createMember($gym, [
            'gym_membership_plan_id' => $plan->id,
            'allow_whatsapp_marketing' => false,
        ]);
        $this->createMember($gym, [
            'gym_membership_plan_id' => $plan->id,
            'phone' => '',
        ]);
        $this->createMember($gym, [
            'gym_membership_plan_id' => $plan->id,
            'is_archived' => true,
        ]);

        $this->assertSameMemberIds(
            [$eligible->id],
            BroadcastMemberQuery::build($gym->id, [])->get(),
        );

        $this->assertSameMemberIds(
            [$eligible->id],
            BroadcastMemberQuery::build($gym->id, [
                'plans' => [$plan->id],
                'membership_type' => ['active', 'inactive'],
                'payment_status' => ['pending', 'completed'],
            ])->get(),
        );
    }

    #[Test]
    public function it_matches_nothing_when_membership_validity_values_are_unknown(): void
    {
        $gym = Gym::factory()->create();
        $active = $this->createMember($gym, ['membership_end' => now()->addMonth()]);
        $this->createMember($gym, ['membership_end' => now()->subDay()]);

        $this->assertSameMemberIds(
            [],
            BroadcastMemberQuery::build($gym->id, ['membership_type' => ['bogus']])->get(),
        );

        $this->assertSameMemberIds(
            [$active->id],
            BroadcastMemberQuery::build($gym->id, ['membership_type' => ['bogus', 'active']])->get(),
        );
    }

    #[Test]
    public function it_returns_only_the_selected_member_in_single_member_mode(): void
    {
        $gym = Gym::factory()->create();
        $plan = MembershipPlan::factory()->create(['gym_id' => $gym->id]);

        $chosen = $this->createMember($gym, ['gym_membership_plan_id' => $plan->id]);
        $this->createMember($gym, ['gym_membership_plan_id' => $plan->id]);
        $this->createMember($gym);

        $this->assertSameMemberIds(
            [$chosen->id],
            BroadcastMemberQuery::build($gym->id, ['member_id' => $chosen->id])->get(),
        );

        $this->assertSameMemberIds(
            [$chosen->id],
            BroadcastMemberQuery::build($gym->id, [
                'member_id' => $chosen->id,
                'plans' => [$plan->id],
            ])->get(),
        );
    }

    #[Test]
    public function it_returns_multiple_selected_members_in_selected_members_mode(): void
    {
        $gym = Gym::factory()->create();

        $first = $this->createMember($gym);
        $second = $this->createMember($gym);
        $notSelected = $this->createMember($gym);
        $optedOut = $this->createMember($gym, ['allow_whatsapp_marketing' => false]);

        $this->assertSameMemberIds(
            [$first->id, $second->id],
            BroadcastMemberQuery::build($gym->id, [
                'member_ids' => [$first->id, $second->id],
            ])->get(),
        );

        $this->assertSameMemberIds(
            [],
            BroadcastMemberQuery::build($gym->id, [
                'member_ids' => [$optedOut->id],
            ])->get(),
        );

        $this->assertNotContains(
            $notSelected->id,
            BroadcastMemberQuery::build($gym->id, [
                'member_ids' => [$first->id, $second->id],
            ])->pluck('id')->all(),
        );
    }

    #[Test]
    public function it_holds_the_eligibility_guard_when_a_member_id_is_supplied_directly(): void
    {
        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create();

        $eligible = $this->createMember($gym);
        $optedOut = $this->createMember($gym, ['allow_whatsapp_marketing' => false]);
        $phoneLess = $this->createMember($gym, ['phone' => '']);
        $archived = $this->createMember($gym, ['is_archived' => true]);
        $fromOtherGym = $this->createMember($otherGym);

        $this->assertSameMemberIds(
            [$eligible->id],
            BroadcastMemberQuery::build($gym->id, ['member_id' => $eligible->id])->get(),
        );

        foreach ([$optedOut, $phoneLess, $archived, $fromOtherGym] as $ineligible) {
            $this->assertSameMemberIds(
                [],
                BroadcastMemberQuery::build($gym->id, ['member_id' => $ineligible->id])->get(),
            );
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use App\Services\TrainerIdentityService;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class TrainerIdentityLinkTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function linking_a_trainer_creates_a_tenant_trainer_identity_and_is_idempotent(): void
    {
        $gym = Gym::factory()->create();
        $trainer = Trainer::factory()->create([
            'gym_id' => $gym->id,
            'email' => 'auto.link.trainer@example.com',
            'user_id' => null,
        ]);

        /** @var TrainerIdentityService $service */
        $service = app(TrainerIdentityService::class);

        $service->linkTrainer($trainer);

        $trainer->refresh();
        $this->assertNotNull($trainer->user_id, 'The trainer roster row must be linked to a user identity.');

        $user = User::query()->findOrFail($trainer->user_id);
        $this->assertSame('auto.link.trainer@example.com', $user->email);
        $this->assertSame(1, $user->gyms()->whereKey($gym->id)->wherePivot('role', DefaultRole::TRAINER->value)->wherePivot('active', true)->count());

        $usersAfterFirstLink = User::query()->count();
        $service->linkTrainer($trainer->fresh());

        $this->assertSame($usersAfterFirstLink, User::query()->count(), 'Linking twice must not create a duplicate identity.');
    }

    #[Test]
    public function creating_a_trainer_without_an_explicit_user_id_auto_links_it(): void
    {
        $gym = Gym::factory()->create();
        $attributes = Trainer::factory()->make([
            'gym_id' => $gym->id,
            'email' => 'observer.link.trainer@example.com',
        ])->getAttributes();
        unset($attributes['user_id']);

        $trainer = Trainer::query()->create($attributes);

        $this->assertNotNull($trainer->fresh()->user_id, 'A newly created trainer must get a user identity automatically.');
    }
}

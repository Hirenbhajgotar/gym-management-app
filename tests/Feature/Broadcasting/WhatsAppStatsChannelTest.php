<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcasting;

use App\Models\Gym;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Broadcast;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;
use Throwable;

/**
 * Authorisation for the gym-private WhatsApp statistics channel.
 */
final class WhatsAppStatsChannelTest extends WhatsAppSetupTestCase
{
    private User $user;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();
        $tenant = Filament::getTenant();
        assert($tenant instanceof Gym);
        $this->gym = $tenant;
    }

    protected function tearDown(): void
    {
        try {
            Filament::setTenant(null);
        } catch (Throwable $_) {
            // ignore
        }

        parent::tearDown();
    }

    #[Test]
    public function active_members_of_the_gym_are_authorised(): void
    {
        $authorizer = $this->channelAuthorizer();

        $this->assertTrue($authorizer($this->user, $this->gym->id));
    }

    #[Test]
    public function inactive_members_of_the_gym_are_denied(): void
    {
        $this->user->gyms()->updateExistingPivot($this->gym->id, ['active' => false]);

        $authorizer = $this->channelAuthorizer();

        $this->assertFalse($authorizer($this->user, $this->gym->id));
    }

    #[Test]
    public function users_of_another_gym_are_denied(): void
    {
        $otherGym = Gym::factory()->create();
        $otherUser = User::factory()->create();
        $otherUser->gyms()->attach($otherGym);

        $authorizer = $this->channelAuthorizer();

        $this->assertFalse($authorizer($otherUser, $this->gym->id));
    }

    private function channelAuthorizer(): callable
    {
        $channels = Broadcast::getChannels();

        $this->assertTrue(
            $channels->has('gym.{gymId}.whatsapp'),
            'The gym WhatsApp statistics channel must be registered.'
        );

        return $channels->get('gym.{gymId}.whatsapp');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Developer;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CryptValueCommandTest extends TestCase
{
    #[Test]
    public function it_encrypts_a_value_and_prints_the_result(): void
    {
        $exitCode = Artisan::call('dev:crypt', [
            'value' => 'secret-token-123',
            'action' => 'encrypt',
        ]);

        $output = trim(Artisan::output());

        $this->assertSame(0, $exitCode);
        $this->assertNotSame('', $output);
        $this->assertSame('secret-token-123', Crypt::decrypt($output));
    }

    #[Test]
    public function it_decrypts_a_value_and_prints_the_result(): void
    {
        $encrypted = Crypt::encrypt('meta-access-token-xyz');

        $this->artisan('dev:crypt', [
            'value' => $encrypted,
            'action' => 'decrypt',
        ])
            ->expectsOutput('meta-access-token-xyz')
            ->assertExitCode(0);
    }

    #[Test]
    public function it_accepts_case_insensitive_action_flag(): void
    {
        $encrypted = Crypt::encrypt('case-test');

        $this->artisan('dev:crypt', [
            'value' => $encrypted,
            'action' => 'DECRYPT',
        ])
            ->expectsOutput('case-test')
            ->assertExitCode(0);
    }

    #[Test]
    public function it_fails_when_action_is_invalid(): void
    {
        $this->artisan('dev:crypt', [
            'value' => 'anything',
            'action' => 'hash',
        ])
            ->expectsOutputToContain('Invalid action [hash]. Allowed values are: encrypt, decrypt.')
            ->assertExitCode(1);
    }

    #[Test]
    public function it_fails_gracefully_when_decrypting_an_invalid_payload(): void
    {
        $this->artisan('dev:crypt', [
            'value' => 'not-a-valid-encrypted-payload',
            'action' => 'decrypt',
        ])
            ->expectsOutputToContain('Failed to decrypt value:')
            ->assertExitCode(1);
    }
}

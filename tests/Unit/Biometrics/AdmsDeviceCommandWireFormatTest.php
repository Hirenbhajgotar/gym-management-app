<?php

declare(strict_types=1);

namespace Tests\Unit\Biometrics;

use App\Enums\AdmsUserTableEnum;
use App\Models\AdmsDeviceCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\LightweightTestCase;

/**
 * Wire-format specification tests for ADMS terminal commands.
 *
 * Enforces ZKTeco Push SDK / BioTime standard wire format compliance:
 * - Single PascalCase `Name=` attribute (no duplicate or all-caps `NAME=`).
 * - Privilege attribute `Privilege=0` under `USERINFO`.
 * - Clean token structure without empty tokens (`Passwd=`, `Card=`) or speculative access control (`Grp=1`, `TZ=...`).
 * - Hardware introspection `DATA QUERY USERINFO PIN={pin}` support.
 */
class AdmsDeviceCommandWireFormatTest extends LightweightTestCase
{
    #[Test]
    public function user_add_with_userinfo_schema_produces_device_native_wire_format(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 11,
            'command_type' => 'user_add',
            'command_payload' => [
                'Pin' => '369',
                'Name' => 'Hiren',
            ],
        ]);
        $command->id = 11;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $commandString = $command->toAdmsCommandString();

        $expected = "C:11:DATA UPDATE USERINFO PIN=369\tName=Hiren\tPrivilege=0";
        $this->assertSame($expected, $commandString);

        // Explicit negative assertions against experimental / defective tokens
        $this->assertStringNotContainsString('NAME=', $commandString, 'Must not carry duplicate all-caps NAME=');
        $this->assertStringNotContainsString('Pri=', $commandString, 'Must not carry short Pri= token under USERINFO');
        $this->assertStringNotContainsString('Passwd=', $commandString, 'Must not carry empty Passwd= token');
        $this->assertStringNotContainsString('Card=', $commandString, 'Must not carry empty Card= token');
        $this->assertStringNotContainsString('Grp=', $commandString, 'Must not carry speculative Grp= token');
        $this->assertStringNotContainsString('TZ=', $commandString, 'Must not carry speculative TZ= token');
    }

    #[Test]
    public function user_update_with_userinfo_schema_produces_device_native_wire_format(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 19,
            'command_type' => 'user_update',
            'command_payload' => [
                'Pin' => '369',
                'Name' => 'Hiren Sarla',
            ],
        ]);
        $command->id = 19;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $commandString = $command->toAdmsCommandString();

        $expected = "C:19:DATA UPDATE USERINFO PIN=369\tName=Hiren Sarla\tPrivilege=0";
        $this->assertSame($expected, $commandString);
    }

    #[Test]
    public function user_add_with_legacy_user_schema_produces_legacy_wire_format(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 12,
            'command_type' => 'user_add',
            'command_payload' => [
                'Pin' => '369',
                'Name' => 'Hiren',
            ],
        ]);
        $command->id = 12;
        $command->user_table = AdmsUserTableEnum::User;

        $commandString = $command->toAdmsCommandString();

        $expected = "C:12:DATA UPDATE user Pin=369\tName=Hiren\tPri=0";
        $this->assertSame($expected, $commandString);
    }

    #[Test]
    public function user_delete_with_userinfo_schema_produces_standard_delete_command(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 13,
            'command_type' => 'user_delete',
            'command_payload' => [
                'Pin' => '369',
            ],
        ]);
        $command->id = 13;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $this->assertSame('C:13:DATA DELETE USERINFO PIN=369', $command->toAdmsCommandString());
    }

    #[Test]
    public function user_delete_with_legacy_user_schema_produces_legacy_delete_command(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 14,
            'command_type' => 'user_delete',
            'command_payload' => [
                'Pin' => '369',
            ],
        ]);
        $command->id = 14;
        $command->user_table = AdmsUserTableEnum::User;

        $this->assertSame('C:14:DATA DELETE user Pin=369', $command->toAdmsCommandString());
    }

    #[Test]
    public function user_query_is_recognized_as_pin_addressed_command(): void
    {
        $command = new AdmsDeviceCommand([
            'command_type' => 'user_query',
            'command_payload' => ['Pin' => '369'],
        ]);

        $this->assertTrue($command->isPinAddressed());
        $this->assertTrue($command->hasUsablePin());
    }

    #[Test]
    public function user_query_with_userinfo_schema_produces_hardware_introspection_command(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 15,
            'command_type' => 'user_query',
            'command_payload' => [
                'Pin' => '369',
            ],
        ]);
        $command->id = 15;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $this->assertSame('C:15:DATA QUERY USERINFO PIN=369', $command->toAdmsCommandString());
    }

    #[Test]
    public function user_query_with_legacy_user_schema_produces_hardware_introspection_command(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 16,
            'command_type' => 'user_query',
            'command_payload' => [
                'Pin' => '369',
            ],
        ]);
        $command->id = 16;
        $command->user_table = AdmsUserTableEnum::User;

        $this->assertSame('C:16:DATA QUERY user Pin=369', $command->toAdmsCommandString());
    }

    #[Test]
    public function query_all_users_produces_unfiltered_query_command(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 17,
            'command_type' => 'query_all_users',
        ]);
        $command->id = 17;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $this->assertFalse($command->isPinAddressed());
        $this->assertSame('C:17:DATA QUERY USERINFO', $command->toAdmsCommandString());
    }

    #[Test]
    public function query_all_users_with_legacy_user_schema_produces_unfiltered_query_command(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 18,
            'command_type' => 'query_all_users',
        ]);
        $command->id = 18;
        $command->user_table = AdmsUserTableEnum::User;

        $this->assertFalse($command->isPinAddressed());
        $this->assertSame('C:18:DATA QUERY user', $command->toAdmsCommandString());
    }

    #[Test]
    public function staff_privilege_from_command_payload_is_emitted_on_the_wire(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 21,
            'command_type' => 'user_add',
            'command_payload' => [
                'Pin' => 'STAFF-9',
                'Name' => 'Dana Manager',
                'Privilege' => 14,
                'subject_type' => 'staff',
            ],
        ]);
        $command->id = 21;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $wire = $command->toAdmsCommandString();

        $this->assertSame("C:21:DATA UPDATE USERINFO PIN=STAFF-9\tName=Dana Manager\tPrivilege=14", $wire);
        $this->assertStringNotContainsString('Passwd=', $wire);
        $this->assertStringNotContainsString('Grp=', $wire);
    }

    #[Test]
    public function staff_privilege_is_emitted_under_the_legacy_user_schema_too(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 22,
            'command_type' => 'user_add',
            'command_payload' => [
                'Pin' => 'STAFF-9',
                'Name' => 'Dana Manager',
                'Privilege' => 7,
            ],
        ]);
        $command->id = 22;
        $command->user_table = AdmsUserTableEnum::User;

        $this->assertSame("C:22:DATA UPDATE user Pin=STAFF-9\tName=Dana Manager\tPri=7", $command->toAdmsCommandString());
    }

    #[Test]
    public function an_invalid_payload_privilege_falls_back_to_normal_user_privilege(): void
    {
        $command = new AdmsDeviceCommand([
            'id' => 23,
            'command_type' => 'user_add',
            'command_payload' => [
                'Pin' => '369',
                'Name' => 'Hiren',
                'Privilege' => 'not-a-number',
            ],
        ]);
        $command->id = 23;
        $command->user_table = AdmsUserTableEnum::UserInfo;

        $this->assertSame("C:23:DATA UPDATE USERINFO PIN=369\tName=Hiren\tPrivilege=0", $command->toAdmsCommandString());
    }
}

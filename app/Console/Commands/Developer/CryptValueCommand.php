<?php

declare(strict_types=1);

namespace App\Console\Commands\Developer;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class CryptValueCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dev:crypt
                            {value : The value to encrypt or decrypt}
                            {action : The operation to perform (encrypt or decrypt)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Encrypt or decrypt a value using Laravel Crypt';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $value = (string) $this->argument('value');
        $action = strtolower(trim((string) $this->argument('action')));

        if (! in_array($action, ['encrypt', 'decrypt'], true)) {
            $this->error("Invalid action [{$action}]. Allowed values are: encrypt, decrypt.");

            return self::FAILURE;
        }

        if ($action === 'encrypt') {
            $this->line(Crypt::encrypt($value));

            return self::SUCCESS;
        }

        try {
            $decrypted = Crypt::decrypt($value);
        } catch (DecryptException $exception) {
            $this->error('Failed to decrypt value: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $output = is_string($decrypted)
            ? $decrypted
            : json_encode($decrypted, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        $this->line($output);

        return self::SUCCESS;
    }
}

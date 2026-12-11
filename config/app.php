<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Fluxfitness'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => env('APP_TIMEZONE', 'UTC'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', is_string($keys = env('APP_PREVIOUS_KEYS')) ? $keys : ''),
            fn (string $key): bool => $key !== '',
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    'editor' => 'antigravity',

    'default_country_code' => '+91',
    'default_country_iso' => 'IN',

    'contact_email' => env('CONTACT_EMAIL', 'contact.fluxfitness@gmail.com'),
    'contact_phone' => env('CONTACT_PHONE', '+919265098227'),
    'contact_whatsapp' => env('CONTACT_WHATSAPP', '918469290865'),
    'trusted_proxies' => env('TRUSTED_PROXIES'),
    'system_tenant_id' => env('SYSTEM_TENANT_ID', 'system'),
    'backup_mail_to' => env('BACKUP_MAIL_TO', 'example@fluxfitness.com'),
    'meta_verification_link' => env('META_VERIFICATION_LINK', 'https://business.facebook.com/settings/verification/'),
    'low_whatsapp_message_balance_threshold' => env('LOW_WHATSAPP_MESSAGE_BALANCE_THRESHOLD', 5),
    // Legacy global fallback, retained only when neither a tenant nor a
    // provider value exists. New code should read the provider-aware defaults
    // below through BroadcastLimitResolver.
    'whatsapp_broadcast_limit_per_day' => env('WHATSAPP_BROADCAST_LIMIT_PER_DAY', 2),
    'whatsapp_broadcast_cooldown_minutes' => env('WHATSAPP_BROADCAST_COOLDOWN_MINUTES', 60),

    'whatsapp_broadcast_limits' => [
        // Twilio exposes no readable daily cap, so its allowance is a default
        // that the tenant may override. WABA defaults are overwritten only by
        // a future authoritative Meta sync (see ADR-0024).
        'providers' => [
            'waba' => [
                'daily_allowance' => env('WHATSAPP_WABA_BROADCAST_DAILY_ALLOWANCE', 2),
                'cooldown_minutes' => env('WHATSAPP_WABA_BROADCAST_COOLDOWN_MINUTES', 60),
            ],
            'twilio' => [
                'daily_allowance' => env('WHATSAPP_TWILIO_BROADCAST_DAILY_ALLOWANCE', 2),
                'cooldown_minutes' => env('WHATSAPP_TWILIO_BROADCAST_COOLDOWN_MINUTES', 60),
            ],
        ],
    ],

    'platform_state_badges' => [
        'gyms_powered' => [
            'title' => 'Gyms Powered',
            'value' => '40+',
        ],
        'members_managed' => [
            'title' => 'Members Managed',
            'value' => '2,400+',
        ],
        'retention_rate' => [
            'title' => 'Retention Rate',
            'value' => '94%',
        ],
    ],

    'transaction_deadlock_max_attempts' => (int) env('TRANSACTION_DEADLOCK_MAX_ATTEMPTS', 3),

    'custom_import_action' => (bool) env('CUSTOM_IMPORT_ACTION', true),
    'test_password' => (string) env('TEST_PASSWORD', 'password'),
];

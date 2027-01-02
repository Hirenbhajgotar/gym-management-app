<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Template media disk
    |--------------------------------------------------------------------------
    |
    | The filesystem disk used to store WhatsApp template header media. It
    | defaults to the local public disk; swapping to S3 later is a config
    | change. Public visibility and an HTTPS URL are required for provider use.
    |
    */

    'template_media_disk' => env('WHATSAPP_TEMPLATE_MEDIA_DISK', 'public'),

    'template_media_directory' => 'whatsapp-templates',
];

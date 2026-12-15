<?php

declare(strict_types=1);

return [

    'vault' => [
        // Base64-encoded 32-byte master key. Generate with `php artisan vault:generate-key`.
        'key' => env('LETTERBRIDGE_VAULT_KEY'),

        // Encrypted files live outside public/, so the web server can never serve them directly.
        'path' => storage_path('app/private/vault'),
    ],

    'uploads' => [
        // Laravel's file "max" rule counts kilobytes: 10,240 KB = 10 MB.
        'max_kilobytes' => 10_240,

        // Decoding an image needs about 4 bytes per pixel, so very large images
        // are refused before decoding. 50 megapixels is above any normal phone photo.
        'max_image_pixels' => 50_000_000,
    ],

];

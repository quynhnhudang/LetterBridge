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
        // are refused before decoding. 50 megapixels covers 48 MP phone photos.
        'max_image_pixels' => 50_000_000,

        // Stored images are scaled down so their longer side is at most this
        // many pixels: about 300 DPI on an 11-inch page, which is what OCR
        // needs. See docs/adr/0004-scale-down-stored-images.md.
        'max_long_edge_pixels' => 3_300,
    ],

];

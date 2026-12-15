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

    'reading' => [
        // PDFs with more pages than this are not read at all. Letters are
        // rarely longer, and every page can need OCR, which takes seconds.
        'max_pages' => 10,

        // A "word" is a run of two or more letters (see TextAmount). A page
        // with fewer words than this is also read with OCR, and a document
        // with fewer words in total is marked unreadable. Measured with
        // Tesseract 5.3: blank pages and noise give 0 words, a page of
        // speckles gives 1, and even a short letter gives well over 20.
        'min_words' => 10,

        // Private folders for decrypted files while they are read. Each is
        // deleted afterwards; leftovers older than an hour are pruned.
        'workspace_path' => storage_path('app/private/tmp'),
    ],

];

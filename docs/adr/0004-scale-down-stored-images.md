# ADR 0004: Scale stored images down to 3,300 pixels

**Status:** Accepted, Phase 1 hardening

## Context
Uploaded photos are decoded with GD to remove metadata and turn them upright. A decoded image needs about 4 bytes per pixel, and `imagerotate()` makes a second full copy. Measured in Sail, cleaning a sideways 48 MP photo peaked at 425 MB for the whole PHP process. In this image GD uses the system libgd, whose memory PHP does not count, so `memory_limit` neither limits nor reports it (`memory_get_peak_usage()` stayed at 10 MB).

## Decision
`ImageSanitizer` checks the size in the header, decodes, scales the image down so its longer side is at most 3,300 pixels (`letterbridge.uploads.max_long_edge_pixels`), and only then rotates. 3,300 pixels is about 300 DPI on an 11-inch page, which is what Tesseract needs. `max_image_pixels` stays at 50 MP, and `memory_limit` is set to 384M in Sail's `php.ini`.

## Consequences
- Measured peak (`ru_maxrss`) for a sideways photo: 24 MP 241 → 177 MB, 48 MP 425 → 273 MB, 50 MP 440 → 277 MB.
- The stored image is the only copy: the original resolution is lost. Very small print photographed from far away may OCR worse than it would at full resolution.
- Decoding the full-size image is still needed (GD cannot decode at a reduced size), so peak memory still grows with the upload's pixel count up to the 50 MP cap.
- Hosting must allow about 300 MB per upload request in the process, not only in `memory_limit`.

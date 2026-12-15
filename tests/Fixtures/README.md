# Test fixtures

Every file here is synthetic. The company, account number, GPS position and
camera are made up. No real letter or photo was used.

| File | What it is | Used to test |
| --- | --- | --- |
| `sample-letter.pdf` | One-page PDF with a text layer from "Sample Utility Co. (fictional)" | PDF uploads; reading a PDF's text layer |
| `rotated-with-gps.jpg` | 40 × 20 JPEG, left half red and right half blue, with EXIF orientation 6, GPS 0°30′N 0°30′E, a fake camera make and model, and the text `SYNTHETIC-FIXTURE-MARKER` | Metadata removal and applying the rotation |
| `with-metadata.png` | 30 × 10 green PNG with a text comment and an XMP description containing `SYNTHETIC-FIXTURE-MARKER` | PNG metadata removal |

## Rebuilding

```sh
php tests/Fixtures/generate.php

cd tests/Fixtures
exiftool -overwrite_original -Orientation#=6 \
  -Make="Letterbridge Test Camera" -Model="Fixture Model 1" \
  -ImageDescription="SYNTHETIC-FIXTURE-MARKER" \
  -GPSLatitude=0.5 -GPSLatitudeRef=N -GPSLongitude=0.5 -GPSLongitudeRef=E \
  rotated-with-gps.jpg
exiftool -overwrite_original -Comment="SYNTHETIC-FIXTURE-MARKER" \
  -XMP-dc:Description="SYNTHETIC-FIXTURE-MARKER" with-metadata.png
```

`generate.php` overwrites the images, so always run the exiftool commands after it.
exiftool is only needed to rebuild the fixtures, not to run the tests.

## Drawn during tests

`tests/Feature/Reading/RealToolsTest.php` draws its OCR test pages with GD and
the DejaVu font when it runs: a "photo" of a fictional water bill, the same
page as a scanned PDF with no text layer, and a page of speckles that should
be reported as unreadable. Nothing is committed for them.

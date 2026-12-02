---
name: gd-webp-read
description: Reading WebP with GD: bundled GD ends the request on an animated or cut-short WebP before PHP 8.2 and decodes the first frame on 8.6; pg_image_webp_gd_readable(), pg_image_from_string()
---

## Why can a WebP end the request?
- PHP's bundled GD before 8.2 reports a WebP it cannot decode with `zend_error(E_ERROR)` (`ext/gd/libgd/gd_webp.c`: "gd-webp cannot get webp info", "gd-webp cannot allocate temporary buffer"). `@` does not stop it; on PHP 7 it even hides the message (exit 255, blank page). From 8.2 it is a warning and false. A build on the system libgd (`GD_BUNDLED` 0) warns on every version.
- GD before PHP 8.6 cannot decode an animated WebP, one cut short (a copy or transfer that did not finish) or one with damaged image data. The bundled GD of PHP 8.6 decodes an animated WebP's first frame.
- Encoding is the same there: `imagewebp()` on a palette image is a fatal error ("Paletter image not supported by webp"), hence the engine's palette-to-truecolor rule (image-processing-engine.md).

## What did it break, and what checks it now?
- Before #1446, on PHP 7.3–8.1 (bundled GD): the Edit file screen of an animated or cut-short WebP and the order screens with such a contact picture were a blank page (`get_dominant_area_color()`), and so was the account menu's profile picture save when sent such a WebP (the browser normally sends a JPEG it drew). On 7.1–8.1: Optimize, an upload or a derivative of a cut-short WebP (`pg_image_gd_read()`), and every request for the panel icon when its file is such a WebP and the server has no Imagick (`manifest_icon.php`).
- `pg_image_webp_gd_readable($bytes)` (`includes/image_engine.php`) is asked first on every PHP version, in `pg_image_gd_read()`, `pg_image_from_string()` and `pg_app_icon_render()`: the RIFF size and every chunk within the bytes, a `VP8 ` key frame with its start code and first partition, or the `VP8L` signature; VP8X with the animation flag, ANIM or ANMF is refused.
- Refused bytes give false: the grey fallback colour, the picture kept as it came, a `failed` engine report, the shipped icon.
- Until #13035 it was asked only below 8.2, so on 8.6 an animated WebP got its first frame's accent colour, and as a profile picture was stored as a squared still instead of kept as it came.
- Not told: a whole file whose image data is damaged (a lossless stream, the first partition) still ends the request before 8.2; only decoding finds it. A derivative tries such a file once (`.try`, image-derivatives.md).

## Why pg_image_from_string()?
- `imagecreatefromstring()` reads WebP only from PHP 7.3. Before it a WebP gave the grey accent colour, and a WebP sent as the profile picture was kept as it came: not squared, not shrunk, its metadata kept.
- `pg_image_from_string($binary, $path = '')` (`includes/fn/image.php`): the check above, `imagecreatefromstring()`, and on 7.1–7.2 `imagecreatefromwebp()` on `$path` (the file the bytes came from) or a temporary copy that is deleted. Callers: `get_dominant_area_color()`, `pg_contact_photo_store()`. A new GD read of bytes that may be WebP uses it.

## What stops a picture too large to decode?
- `pg_contact_photo_store()` asks `pg_image_ensure_memory()` with the declared size before GD decodes the profile picture, and refuses it ("The picture is too large to process.") when it does not fit: before #4624 a tiny PNG declaring 30000 x 30000 ended the request with a fatal memory error (`tests/contact_photo_store_test.php`).

## How is it tested?
- `tests/image_webp_read_test.php`: the check, `pg_image_from_string()` with and without a path, the accent colour, `pg_image_gd_read()` and the engine report, and the doors (each reader asks the check with no version condition). Before #1446 the run ended with the fatal error on 7.1–8.1; before #13035 the animated cases failed on 8.6.

Related: docs/memory/platform/image-files-left-alone.md, docs/memory/platform/image-processing-engine.md

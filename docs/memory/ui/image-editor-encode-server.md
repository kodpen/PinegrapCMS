---
name: image-editor-encode-server
description: The server's own GIF, APNG and animated WebP writers (anim_encode.php), PHP twins of pg_image_editor_encode.js: encoder array, frames, timing, missing formats
module: anim_encode, anim_encode_gif, anim_encode_true
---

## What writes an animation on the server?
- `includes/fn/anim_encode.php` (shared, loaded where used, not by `functions.php`), `anim_encode_gif.php` (GIF) and `anim_encode_true.php` (APNG and WebP), added by PS3 of `plans/picture-text-animation.md` (#14679).
- They write what the browser's writers write (`image-editor-encode.md`, `image-editor-render.md`): same palette, LZW, delays, loop counts, changed rectangles, PNG row filters, WebP chunks.
- The translation job writes a GIF, APNG or WebP language copy with them, the encoder kept between its runs (`core/picture-text-animation-server.md`).

## How is an encoder used?
- `pg_anim_encoder($format, $opts)` answers a plain array (strings and numbers only, so a job may keep it between runs); `pg_anim_encode_sample()`, `pg_anim_encode_frame($enc, $image, $ms)`, `pg_anim_encode_end()` answer `bytes`, `mime`, `frames` or `error`.
- `pg_anim_encode($format, $frames, $opts)` does it at once; samples default to eight frames spread as `M.animSamples()` picks them (`pg_anim_encode_sample_picks()`). Without a sample the first frame is its own.
- A frame is a GD image, an Imagick image or raw RGBA bytes (w x h x 4). GD's 7-bit alpha is widened as GD's PNG writer does.
- `$opts`: `width`, `height`, `loop` (plays, 0 forever), `dither` (GIF), `webp` (a callable still encoder), `fps`.

## How is a frame timed?
- With `fps` each frame lasts as the browser's frame of that number: GIF `delayAt()` hundredths, WebP `msAt()` ms, APNG one over the fps per frame.
- Without it each `frame()` names its milliseconds: GIF hundredths carried over the elapsed time (never under 2), WebP the ms, APNG ms over 1000 (hundredths over 100 past 65535).
- A frame equal to the one before lengthens it (APNG, WebP); GIF writes a one-pixel frame as the browser does.

## What does a host lack?
- `pg_anim_encode_formats()`: GIF always, APNG with zlib (`gzcompress`), WebP where GD writes a still WebP or the caller passes `webp`. Else the encoder answers `error` `unavailable`; `size` is a frame of the wrong size, `still` a still encoder that gave no WebP.
- A WebP frame is GD's still at quality 90; only its `ALPH`, `VP8 `, `VP8L` go into the `ANMF`. APNG data is `gzcompress()` level 9, so its bytes differ from the browser's deflate while the filtered rows are the same.

## How far is it the browser's twin?
- `tests/anim_encode_test.php` runs the same frames through Node: GIF (plain, see-through, dithered) and WebP byte for byte, APNG chunk for chunk with equal inflated rows. Dithering errors are doubles here, Float32 in the browser; the fixtures match.
- The GIF colour cache is per 6-bit cell and filled in frame order; the browser's estimate fills it earlier, so a pixel may rarely take a neighbour colour.
- Speed: a 480 x 480 frame takes about 0.07 s for GIF, less for APNG and WebP on PHP 8.3 (each later frame only its rectangle).

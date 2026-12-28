---
name: qr-code-picture
description: A QR code read in a picture already on the page (PgQrScan.picture): an image element, a canvas or a file in, text and corners out; large photos, a picture of another site, a broken picture
module: qr
---

## How does a screen read the QR code in a picture it already shows?
- `PgQrScan.picture(source, why)` in `assets/js/pg_qr_scan.js`, printed with `pg_qr_scan_script()`; the contract is at the top of the file. It answers a promise: what `PgQrRead.read()` gives, or `null`. It never fails: `why(reason)` is told why there is no answer.
- `pg_qr_read.js` is loaded with the first call. It always reads, also where the browser has a `BarcodeDetector`, so that the answer has the same shape everywhere.
- The corners are in the picture's own pixels (`naturalWidth`), not in the size it is shown at: a screen that draws a frame around the code scales them.
- No screen offers it yet (#20052): where it is offered is the owner's to say. The reasons have no texts yet either; `pg_qr_scan_texts()` speaks of the camera.

## Why is there no answer?
- `none`: no code was read. `origin`: the picture, or something drawn on the canvas, is of another site and the browser keeps its pixels. `broken`: no picture, or one that did not load. `reader`: `pg_qr_read.js` did not load; the next call tries again.

## How is a large photo read?
- A side over 1,400 pixels: reduced to that first, then in overlapping cuts of 1,384 at full size, so that no canvas is as large as the photo (a phone refuses a very large one, and the reader takes 16 million pixels at most).
- Measured in Chromium on a cloud server: a 4,000 x 3,000 photo takes 0.1 s when its code is large, 1.1 to 1.4 s with a code of 3 pixels a module or with none; 8,064 x 6,048 without a code about 5 to 6 s. A phone takes several times that, so a screen shows that it is reading.
- The page breathes between two cuts; one cut holds it for 0.15 to 0.3 s there.

## What about a picture cut out along the edge of its code?
- Read: it is drawn with 8 white pixels around it, as `PgQrRead` finds no corner mark that touches the picture's edge. A light code on a dark ground cut out like this is not read.

## What about dark mode and transparent pictures?
- A light code on a dark ground is read, with `inverted: true`. A picture turned dark only by CSS (`filter: invert()`) is read as its file is.
- Transparent counts as white. A white code on a transparent ground, made for dark pages, is therefore not read (`none`).

## Why is the whole picture drawn, moved, and not cut with drawImage()?
- Chromium measures the cut of a `srcset` "2x" image in the file's pixels, while `naturalWidth` says half of them: the cut held a quarter of the picture and nothing was read.

Test: `tests/qr_picture_test.php` (Node).

Related: docs/memory/core/qr-code-scanner.md, docs/memory/core/qr-code-generator.md

---
name: qr-reader-own
description: Plan (owner 2026-12-24, poll 433): a QR reader of our own in JavaScript, no library, first for the event door on iPhone Safari, made so other screens can use it; steps QR1-QR4
priority: 6
---

## What is it for?
- The door screen reads a ticket through the browser's `BarcodeDetector`; Safari on an iPhone has none, so staff type the code (#19207).
- Owner (2026-12-24, poll 433, asked whether a small library may be shipped): "Biz yazalım okuyucuyu hemde başka amaçlar için kullanımlık da yaparız mesela belge içi QR veya artifact canvas ta bir yerde de".
- So no library is added: the product gets a reader of its own, one module that any screen can call.

## What holds for every step?
- Two parts, kept apart. The reader: a picture's pixels in, the text out, nothing of a camera, a screen or the DOM in it. The scanner: a camera's frames given to the reader, for the screens.
- Written for this product: no code copied from a library, no dependency, no bundle; a screen loads the files only when it needs them.
- It reads what `includes/fn/qr.php` draws (`core/qr-code-generator.md`): versions 1 to 10 at least, every error level, numeric, alphanumeric and byte text in UTF-8. Kanji and the larger versions are left out and answer "not read", never a wrong text.
- A wrong text is worse than none: the error correction is done in full, and a code that does not pass it is not read.
- Where the browser has `BarcodeDetector` the scanner uses it, as today; the reader is the way for a browser without it. Both give the same text for the same code.
- The camera stays in the browser: no frame leaves the page.
- No schema, no setting, no right. Texts through `lang()`, Turkish by `tools/tr_add.php`.

## Which steps?
Claimed as `[plan:qr-reader-own] QR1 — …`. The plan's holder marks lines `free`; a line without the word waits.

- QR1 (M) `free` The reader, `assets/js/pg_qr_read.js`: grey levels and threshold, the three corner marks, the version and the alignment mark, the grid read through a perspective, format and mask, the blocks put in order, Reed-Solomon correction, the text. Tests run it under Node: codes drawn by `pg_qr_matrix()` read back at every level; turned, mirrored, skewed, blurred, with a spoiled corner; a picture without a code gives nothing. The step says how the test runs where Node is missing.
  - For QR2 and QR3: `PgQrRead.read(pixels, width, height)` takes a canvas's `getImageData().data` and answers `{text, …, corners}` or `null` for "not read"; the contract is at the top of the file. Versions 1 to 13.
  - A 640x480 frame takes 10-15 ms, a 1280x720 one 30-45 ms (Node, a server's processor; a phone several times that): hand over the frame's middle at about 640 pixels.
- QR2 (S) after QR1: the scanner, one call for a screen (a video element in, each new text out, about five frames a second, the middle of the frame first), and its use at the event door (`event_check_in.js`) and the volunteer check-in (`volunteer_check_in.js`). The typed code stays. Screen check: both screens with a picture fed in place of the camera, and the PR says a real iPhone was or was not tried.
- QR3 (S) after QR1: reading a QR in a picture that is already on the page: one call that takes an image, for a document and for the canvas. Where it is offered on those screens is the owner's to say first; the step builds the call and its test only.
- QR4 (S) after all, by the architect: `core/qr-code-reader.md` written, `commerce/event-tickets-check-in.md` and `core/volunteer-hours.md` given their line, this file deleted.

## What is left out?
- Barcodes with bars (EAN, Code 128): the packing screen (`pack.js`) keeps `BarcodeDetector` and the typed code.
- Reading several codes in one picture; reading from a file the visitor uploads on the site.

Related: docs/memory/core/qr-code-generator.md, docs/memory/commerce/event-tickets-check-in.md, docs/memory/core/volunteer-hours.md

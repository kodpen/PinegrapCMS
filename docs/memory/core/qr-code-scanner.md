---
name: qr-code-scanner
description: The camera scanner (PgQrScan) of Ticket check-in and the volunteer check-in: one call for a screen, own reader on iPhone and Firefox, when the camera is let go, what a missing camera says
module: qr
---

## How does a screen read QR codes with the camera?
- `assets/js/pg_qr_scan.js`: `PgQrScan.on(video, options)` answers a scanner with `start()`, `stop()`, `wanted()`, `forget()` and `again(ms)`; the contract is at the top of the file. The page prints it with `pg_qr_scan_script()` and its texts with `pg_qr_scan_texts()` (`includes/fn/qr.php`).
- Used by Ticket check-in (`event_check_in.js`) and the volunteer check-in (`volunteer_check_in.js`). The packing screen (`pack.js`) reads bar codes too and keeps its own way.

## Which reader reads?
- The browser's `BarcodeDetector` where it knows `qr_code`; else the product's own `PgQrRead` (`pg_qr_read.js`), loaded when the camera is first opened. A `BarcodeDetector` that fails five frames in a row (Android without Google's service) is left for the own reader.
- About five frames a second. A frame that takes longer than its place skips the next ones; frames never queue.
- The own reader is given the square middle of the frame, the part the screen shows, at 640 pixels at most.
- The own reader reads versions 1 to 40 (#22591). Kanji and character sets it does not know are left out, never a wrong text.
- It finds one code a picture. A new text is therefore looked for again with the found code painted over, so that "Several tickets in view" is said on an iPhone too.

## When is a text new?
- One showing is one text, however long it is held. Out of view for two seconds and for two frames read without it, it is a new one: on a phone whose frame takes longer than two seconds the time alone would give a held ticket again and again (#22591). Another code is new at once.
- The screen's `found` callback answers `false` while it is busy: the text is offered again. `again(ms)` offers a text still in view once more (no answer came).

## When is the camera let go?
- Stop, page left, tab hidden, phone locked. After the last three it opens again by itself when the page is back, unless Stop was pressed.
- A camera that ends while in use (another app took it, it was unplugged) says so and gives the button back.

## What does the screen say when there is no camera?
- A reason each: refused, missing, taken by another app, page opened over http, a browser that gives pages no camera, the reader not loaded, the camera lost while in use. The typed code works in every case; the volunteer page has none and points to the phone's own camera.

Test: `tests/qr_scan_test.php` (Node), `tests/event_check_in_door_test.php`.

Related: docs/memory/core/qr-reader-hunt.md, docs/memory/core/qr-code-generator.md, docs/memory/commerce/event-tickets-check-in.md, docs/memory/core/volunteer-hours.md

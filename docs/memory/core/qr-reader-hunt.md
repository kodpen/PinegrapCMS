---
name: qr-reader-hunt
description: Bug hunt of the own QR reader and its scanner at the event door and the volunteer check-in (2026-12-28, #22591): what was looked at, what was fixed, what was left
module: qr
---

## What was looked at in the QR reader and the door's scanner?
- The reader (`assets/js/pg_qr_read.js`): every version, level, mask and mode `includes/fn/qr.php` writes, turned, slanted, mirrored, inverted, small and blurred codes, several codes in one picture, pictures without a code.
- The scanner (`pg_qr_scan.js`): a missing, refused or lost camera, the page hidden and back, one text in many frames, an answer under way, no connection; a picture already on the page.
- Ticket check-in and the volunteer check-in, in a browser with a stand-in camera.

## What was fixed (#22591)?
- A ticket held up on a phone whose frame takes over two seconds was offered again at every frame, and the guest just let in read "Already checked in". A text is new only after two seconds and two frames without it.
- A volunteer poster printed with `http://` or without `www.` was not opened. The scheme and `www.` are not compared; the page opens the poster's path at its own address.
- Versions 14 to 40 were not read, though the site draws them: a poster of a long place name in Cyrillic is version 19.
- A picture cut out along the edge of its code was not read: the reader needs a light margin, now drawn around the picture (`qr-code-picture.md`).
- A readable code beside one the reader leaves out (Kanji, a character set it does not know) was not read when the other was met first.

## What was clean?
- No wrong text was ever given; a picture without a code answers null and ends in time (at most 162 ms on a server's processor).
- A volunteer poster or another site's address at the event door says the code is not known. A late answer after the event was changed is dropped.

## What was left, and why?
- At 3 pixels a module a code is read less surely in a 640 pixel picture (46 to 74 of 80) than at 400 or 500 (80 of 80): the next frames read it.
- Versions 14 to 35 want 4 pixels a module or more: held close, or a sharper picture.
- An inverted code cropped without a margin and an SVG without a size are not read.
- No light button for a dark door and no sound of an answer on an iPhone: features, not faults.
- No real phone was at hand.

Related: docs/memory/core/qr-code-scanner.md, docs/memory/core/qr-code-picture.md, docs/memory/core/volunteer-hours.md

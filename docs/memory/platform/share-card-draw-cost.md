---
name: share-card-draw-cost
description: What a get_share_card.php request costs, measured (PR #17302): no session, a served card in milliseconds, a drawing 100-130 ms, a large PNG logo once per logo through its small copy
module: share_card
---

## Why was get_share_card.php slow?
- Problem reports showed 21 of its 39 hits over 1,000 ms. Most hits are first draws: a link preview asks for a card once, then the immutable cache answers.
- Measured on ImageMagick 6.9 Q16: a card without a logo draws in 100-130 ms (the title's letters about 90 ms, the PNG about 25 ms). A 3,900 x 4,000 PNG Organization Logo added about 600 ms to every card, decoded whole and shrunk each time. A slower shared host passes a second there.

## What does the drawing do with a large logo now?
- `pg_share_card_logo_small()` keeps a copy at twice the logo's drawn box in the card folder, `cache/share/logo-<md5 of its stamp>.png`, made once by `pg_image_draw_picture_reduced()`. Every later card reads the copy: 745 ms became 103 ms locally.
- Twice the box is the size `pg_image_draw_picture()` brings a large picture to before it places it, with the same Lanczos filter, so the card shows the same pixels (peak difference one level of 255). `pg_share_card_logo_small_size()` answers null for a logo not over twice its box: it is drawn from its own file.
- The signature still signs the logo's own stamp, so no address changes. A replaced logo has a new stamp and a new copy.
- A logo the renderer refuses (more than one frame, a non-sRGB profile) gets no copy and fails the card as before.
- The copy is touched when drawn from and swept after 30 days unused (`pg_share_card_sweep()`).
- Why not `pg_process_image_file()`: the copy is no file of the site, only the renderer's own resample kept; the engine's resize would not give the renderer's pixels.

## Does the request wait on a session?
- No. `get_share_card.php` defines `PG_NO_SESSION`, so it never waits behind the session lock of the same browser (the `page_view.php` finding, `visitors/page-view-beacon-session-wait.md`, does not apply).

## What is left, with its cost?
- A served card: `init.php`, the order file, the logo's stamp (`getimagesize()` of the file, or one `files` row for a stored logo), two or three small queries of `pg_share_card_public()`, then `readfile()`. A few milliseconds.
- The first drawing after a server build change runs the drawing probe (`pg_image_draw_can()`), about 190 ms, once.
- A logo in the object store is fetched to `data/cache/objects` by `pg_file_local_copy()` once and reused while its size matches.
- The title drawn letter by letter (`pg_image_draw_item()`, about 90 ms) is the drawing's largest part now. It is shared with the designer's renderer and not changed here.

Related: docs/memory/platform/share-card-address.md, docs/memory/platform/session-lock-light-requests.md

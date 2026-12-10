---
name: decisions-made-product-198
description: Decisions made, product part 198 (2026-12-10): the live picture burst of the New design window's Template tab (#14762) is fixed before 2026.11.0 is released
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-197.md`.

## What must be fixed before 2026.11.0 is released?
- Owner (2026-12-10, said to the architect directly): "bu sorunu 2026.11.0 lansman öncesi çözmeliyiz". The problem is issue #14762: on the Visual Page Editor home, "New design", the "Template" tab starts every template card's live picture at the same moment.
- 2026.11.0 is not released while #14762 is open. The release's maker checks it before building the release branch (`release/release-status.md`).

## What did the owner see?
- On two of his live sites on one shared LiteSpeed host (2026-12-10, both on the 2026.11.0 beta): opening the tab gave `503 Service Unavailable`, then the server's own `403 Forbidden` page for every address of every site on that server for some minutes, to his address only.
- While the pictures loaded, a phone on mobile data, not signed in, got the site's "temporarily busy" answer: the site is down for its visitors as long as the burst lasts.
- Measured on one site: about 21 `design_preview.php?...&still=1` requests in one minute, each 9 to 15 s and 83 to 151 MB of peak memory; the database refused connections with error 1203 (`max_user_connections`); `view_system_styles.php` itself averaged 264 MB.

## What is the fix, and what is not decided?
- In the issue: `assets/js/pg_live_picture.js` loads two or three frames at a time, a template's still is cached, and the memory one still and the editor home need is brought down. No owner decision is needed for these.
- Not decided: whether the template pictures become stored thumbnails instead of live frames. By the owner's decision of 2026-11-05 (`decisions-made-product-35.md`, as `designer/design-live-pictures.md` records it) stored thumbnails come only as a new plan, if the frames prove too heavy on a real site; this is that evidence, and the question was put to him on 2026-12-10. Until he answers, the pictures stay live frames (`designer/design-live-pictures.md`).

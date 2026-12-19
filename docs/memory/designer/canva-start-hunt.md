---
name: canva-start-hunt
description: Bug hunt of the Canva start of the New design window (#16930): seven faults fixed, what read clean, what was left
module: canva_start
---

## What was fixed? (#16930)
- A file dropped beside the drop place (on the tiles or rows, once it had shrunk) was opened by the browser in place of the panel, leaving the stored pages. The pane takes files anywhere.
- An error answer to "Next" (ended session, stale token) opened the colours card with "No colour was found". It is a red row; Next works again.
- A ZIP, which Canva gives for several pages as PNG, was refused as "not a PNG". It has its own reason, in the browser and on the server.
- A palette PNG's see-through pixels became black in the sample and halved its colours' weight. The sample starts clear.
- Cancel or the window's close kept the refused files' red rows; they showed when the window was opened again. Leaving clears them.
- The head counted files by name: two "1.png" read "2 pages from 1 file". A page counts by its stored id.
- A page over 40 megapixels that the upload cap shrank was stored without colours: the check used the uploaded size, not the stored file's.

## What read clean?
- CSRF (`validate_token()`) and the role gate: the `canva_*` sub actions are outside the content roles' allow-list, so Manager (2) and below get the JSON refusal.
- `canva_drop` deletes only ids this session stored and no saved page, region, design or shared component names; a hand-posted id is ignored.
- The kind is read from the bytes (a JPG named .png is stored as .jpg; an SVG, a WebP, a zero-byte file and a script are refused); the single-file limit; Turkish letters, `#` and `%` in a name (the page keeps the letters, the stored name is ASCII); two files of one name are stored apart.
- The 20-page cap, the order chosen (`inPageOrder()`), the bin, Stop on a sent upload, a one-colour or greyscale picture (no colour, the card says so), near colours joined.
- Every message goes through `lang()` and names the file.

## What was left?
- Not proven here: `pg_canva_measure()` opens the picture with GD without `pg_image_ensure_memory()`. With PHP's bundled GD a picture under 40 megapixels can pass `memory_limit`; the test machine's system libgd does not count against it.
- Product, not faults: Exit from a design never saved leaves its Canva files in the file manager (`start-abandoned-cleanup.md`); queued files show no row until sent; a ZIP is not unpacked; the brand and second colour may be the same swatch.

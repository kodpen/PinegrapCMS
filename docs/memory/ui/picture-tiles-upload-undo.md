---
name: picture-tiles-upload-undo
description: The Pictures card's uploads as tiles with their own bars, refused tiles with Close and Try again, the line under the tiles, Remove and Delete with Undo, Home on the grip (PT2, #12968)
---

## How does an upload show?
- Each file chosen or dropped is at once a `.pg-pic.pg-pic-busy` tile before the Add tile, the photo read from the computer (`URL.createObjectURL`) dimmed under its own bar `.pg-pic-prog` (name, percent). A batch's progress is shared out to its tiles by bytes. The old `#pg_pb_image_progress` bar and `#pg_pb_image_notice` alerts are gone.
- The uploaded tile (built by `software_image_picker()`) takes the busy tile's place. A busy or refused tile is no `.item`: not posted, not counted, not dragged; it keeps the card out of its empty state.
- Refused before sending (not a picture, too big to shrink) or failed: `.pg-pic-fail` with "Not uploaded", the reason and "Close" (the drawing's "Dismiss": its Turkish, "Reddet", is the reject of Content Changes); a failed request or a file the server refused adds "Try again", which uploads that File again in the same place. `placeBatch()` matches add_file.php's answer to the tiles: a `failed` entry by its name, the rest to `files` in order.

## What does the line under the tiles say?
- `#pg_pb_pics_foot` holds the hint until something happens, then one sentence (`footSay()` in `product_builder.js`): "N of M photos uploaded." while batches go and when some failed, "N photos uploaded." with "Compressed: a → b" when it saved over 50 KB and the browser-shrink sentence; the small-photo warning (amber) with "Show", which rings the small tiles (`.is-ringed`), wins over the uploaded sentence; "Nothing was uploaded." when none went.
- The next action (an upload, Choose from Files, a drag, an arrow key or Home on a grip, another Remove) puts the hint back (`footReset()`).

## How do Remove and Undo work?
- Remove and Delete on a tile's grip or Remove ask nothing: the tile is detached and kept with its place; the line says "<file> removed from this product. The file stays in the File Manager." with "Undo", which puts the same element back where it was. The next action drops it for good; nothing is deleted.
- After a remove the focus goes to the same tool of the next tile (else the previous one, else Undo); after Undo to the tile's grip.
- Home on a grip makes the tile the cover (first place) and reads out "Position 1 of N. Cover".

Related: docs/memory/ui/picture-tiles-card.md, docs/memory/plans/product-picture-tiles-screens.md

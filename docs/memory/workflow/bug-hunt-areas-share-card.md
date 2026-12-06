---
name: bug-hunt-areas-share-card
description: Bug hunt of the share card (2026-12-05): the 1200 x 630 PNG of a title, logo and site name; three logo faults that failed or emptied every card, fixed; what read clean, what was left
module: share_card
---

## What was the area?
- `includes/fn/share_card.php`: the wrap, the measure, the signature and address, the order file, the public checks, the drawing under its lock and slot, the answer, the keep and the sweep; read beside `get_share_card.php`, its call in `get_page_content.php` and `pg_image_draw_plan()`.
- Not again: the logo and site name reaching the head (`bug-hunt-areas-site-identity.md`).

## What did it fix? ("[iş] Bug hunt: share card")
- A logo file over the renderer's 12 MB picture limit passed the card's checks, so every card was signed with it and its drawing failed: each address answered 404, worse than the default picture. `pg_share_card_logo_file()` leaves it out now.
- A logo of an extreme shape (100,000 x 1 px) gave a drawn side that rounded to 0, which the renderer refuses: the same 404 on every card. Each side keeps 1 px (`pg_share_card_document()`).
- A logo the general job moved to the object store was no longer in the file folder, so every card was drawn without it. It signs from its `files` row and is fetched through `pg_file_local_copy()` only when a card is drawn (`share-card-address.md`). A page view costs one query only then.

## What was read clean?
- The wrap and its ellipsis, the measure against the renderer's layout, the signature over every shown value, the request shapes, the order file's per-page entries and its lock, the private and archived refusals, the failure mark's hour, the keep and the sweep's name patterns.

## What is left as it is?
- An SVG or GIF Organization Logo is not drawn: the renderer's picture layer reads PNG, JPEG and WebP only. A new format would be a feature.
- The draw unlinks its `.png.lock` after release, and the sweep removes an order's `.json.lock` after 30 days; a request racing either can draw or write once more, with no visible effect.
- A record view's own filters and `product_groups.enabled` are still not checked (`share-card-address.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/share-card-address.md

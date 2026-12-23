---
name: share-card-hunt
description: The bug hunt of share cards (PR #16129): what was fixed, what read clean, what was left
module: share_card
---

## What was fixed?
- A staff preview of a record that is not live (a record view widget, `$pg_sw_form_item_staff`) asked for a card: no record id is set there and the address is the page's own, so the page kind wrote the hidden record's title over the page's own entry in the order file. The page's shared card answered 404 until a visitor opened the bare page again. `pg_share_card_target()` now takes `staff` and gives no card, as the head prints no share tags there.
- The card went out with no validator: a link preview scraping again downloaded the whole PNG. It now carries `ETag: "<signature>"` and answers 304 to a matching `If-None-Match` (`pg_share_card_etag()`, `pg_share_card_etag_matches()`), after the same checks as a 200.
- A phone photo as the Organization Logo stood squashed: its box was measured by the stored sides while the drawing turns the picture. `pg_share_card_logo_file()` measures it upright (`pg_image_display_size()`) and adds `|upright` to its stamp, so a card drawn squashed gets a new address.

## What read clean?
- The signature binds the kind, the id, the title and the site's state; one valid signature never opens another id. The language rides in the title.
- File names are built only from a checked kind, an integer id and 32 hex letters (`pg_share_card_request()`).
- Private, archived and binned pages answer 404; a private page that printed a record's or product's title is skipped. Pages have no publish schedule column.
- The draw lock and the encode slot are `flock`s, freed when a request dies; `pg_image_draw_document()` catches its own failures, so a failed draw always leaves its `.fail` mark. Concurrent first requests: one draws, the rest get 503 with `Retry-After: 5` (as decided).
- Emoji, RTL and letters the font lacks keep the default picture (`pg_share_card_unable()`); a word wider than a line is cut by letters; an empty site name draws nothing at the foot.
- A changed title, logo, colour or name is a new address; a signed-in save marks the page cache dirty, so cached pages print the new one.
- The sweep keeps a card's order file while pages print it or the card is asked for.

## What was left?
- A record view's own filters and access setting (submitter only, logged in) and `product_groups.enabled` are still not checked when a card is answered (`share-card-address.md`).

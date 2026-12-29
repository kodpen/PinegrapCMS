---
name: privacy-order-places
description: Personal data erasure and export: places of other people's orders (product form answers) that carry the person's e-mail address; how they are found, ticked, emptied and exported, and what stays
module: privacy_order_places
---

## What do the two screens name? (architect, 2026-12-28, #23051)
- The places of other people's orders whose answers carry the person's address, as a count with a link to each order and the place's number. Never by the name alone. The card is "Places in other people's orders with this address".
- A place is one piece (`quantity_number`) of an order line; its answers are `form_data` rows with an `order_item_id`.
- Staff tick which places are this person; nothing is ticked by itself, as a firm may type one address for all its places. The row shows the name given there.
- The same card stands on the Answer tab of an erasure and an information request, and by "Send a new link".

## What does an erasure do to a ticked place?
- Every answer of the place goes, its uploads too. The `form_data` rows stay with an empty value, so the order still counts the place and "Edit the answers" can write again.
- The same answers go from `subscriptions.line_answers` and from the `line_answers` of the order's audit lines (`pg_privacy_place_write_copies()`).
- So does the submission the order made of the place ("Submit Form" of the product: a start list), which stays as an empty row. A line does not say which record is of which place: `pg_privacy_place_made_pairs()` pairs them by shared answers, the e-mail address among them; before, only its address went (#23263).
- The order, its invoice, the place, its ticket and the buyer's data stay.
- A place of an event that is not over can be ticked: its ticket stays valid, and the ticket and the door list show the buyer's name, as for any place without a guest's name. The screen says so.
- The audit line keeps `order_places_emptied` and `order_places` (what stays): the count and "order number (place)".

## What happens to a place that is not ticked?
- It loses the address alone, as every answer that is the address does (`personal-data-request-one-person.md`), and is then no longer found by it. Its other answers are emptied by staff with "Edit the answers". Past erasures are not repeated.

## What does the export give?
- Ticked: every answer of the place with its files' names, under Form submissions with the order's number, the place and a `note`. Not ticked: nothing of it.

## How are the ticks checked?
- `pg_privacy_places()` compares them with the list on the server. One that is no match stops the whole erasure before anything is written, and no file is made.
- Status `unticked` of `pg_privacy_erase()` and `pg_privacy_export_build()`: only places were found and none is ticked. Nothing is written, no empty file is sent.
- A request's answer names what is ticked, so ticks changed after the drawer was drawn (`order_places_shown`) make it be drawn again before it is sent.
- An erasure finished later keeps the ticks of its first run (`pg_privacy_places_kept()`), as the gift recipients' (`privacy-gift-recipients.md`).

## What does the lookup cost?
- It uses the index on `form_data.data`: 720,219 answers of 60,000 orders on a sandbox (MariaDB): 0.2 ms for the lookup, 0.4 s for the whole erasure screen (confirmed 1, 2026-12-28).

Test: `tests/privacy_order_places_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md, docs/memory/core/privacy-request-answer.md

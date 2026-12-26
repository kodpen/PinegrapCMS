---
name: pick-pack-notes
description: The Pack screen shows the order's note and the form answers above the lines, a product form's in its line; no e-mail address for the packing right alone; a wave marks orders with a note
module: pack
---

## What does the packer see of what the buyer wrote?
- "Buyer's note": a card right under the scan card with the note written with the order (`order-buyer-note.md`), then this recipient's shipping form answers (a gift note), whole, with their line ends. Neither, no card. An order sent to several addresses shows its note on each: nothing says which parcel it is about.
- A product form's answers stand in the line they belong to, under its name and count; a line answered more than once numbers them "1 of 2". Two order lines of one product are one pack line, so both lines' answers are in it; a bundle's answers are in its first component's line.
- An amber pill "Read the buyer's note" beside the unit count leads to them, so a phone's first screen holds the scan field and the word that something is written.
- Before, neither was read: who packed from the screen without printing the slip sent a present without its card.

## What does a user with only the packing right read?
- Architect (2026-12-23): the buyer's notes for the parcel stay, they are what the packer works with; the right's own row on Edit User says so. The answer of an e-mail address field is not drawn (a parcel with no other answer has no card and no pill), an uploaded file is its name without a link. The orders right reads all of it.
- `pg_pack_rows_shown($rows, $sees_orders)` (pure) decides, on the readers' rows before they are joined. It goes by `field_type`, the field's own type: `form_data.type` is "standard" for an e-mail field.
- Architect (2026-12-23): an answer that is as a whole an e-mail address is left out too, whatever its field's type and whether the field still exists (`pg_pack_answer_is_email()`, pure). A note that names an address inside a sentence stays whole: it is what the packer acts on.

## What stays after the last scan?
- `drawDone()` (`assets/js/pack.js`) empties the screen for "Packed" and "Next order", but keeps the notes card and the lines with answers under it: a one-product parcel closes on its first scan, before the card is written. A pack opened again after it closed shows them too.

## Which code reads them?
- Only the shared readers of `includes/fn/recipient_answers.php`: `pg_recipient_answers_rows()`, `pg_recipient_line_rows()`. An uploaded file is named and linked as the packing slip does it (`file_name`, `pg_pfu_order_answer_html()`); `get_file.php` decides who may open it.
- The API's pack and `order.packed` carry none of it: they name no customer data.

## Does the pick list show them?
- The form answers: no. A pick list row is a product and a shelf summed over a wave's addresses; an answer belongs to one address and is read at the packing table. A card or a ribbon the shop sells is a product line and is picked as one.
- The order's note: a mark at the order and the text once, after the orders, on paper and under the wave's Addresses. The shelf rows stay free of it: they are summed over orders, and one long note among 40 orders must not push the codes apart. The mark stands under the bars, never beside them: a scanner needs the blank margin.
- `pg_pack_wave_notes()` picks them, `pg_pack_order_note()` holds the rule above for the packing right alone.

Tests: `tests/pack_notes_test.php`. Related: docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/gift-for-another-hunt.md

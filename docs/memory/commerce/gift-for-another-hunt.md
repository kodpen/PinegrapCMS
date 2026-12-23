---
name: gift-for-another-hunt
description: Bug hunt of a present bought for somebody else (2026-12-23, #18729): the note on the packing slip and in ShipWorks, the district, MailChimp's gift mark; what read clean, what is left
module: recipient_answers
---

## Does the note written for a present reach the person who packs it?
- A shop asks for it on the shipping form (a custom field of the shipping address page) or on the product's form. The packing slip is the paper that travels with the parcel, so both are on it, whole, with their line ends.
- `pg_recipient_answers_html()` (`includes/fn/recipient_answers.php`) prints the shipping form's answers above the lines. Before #18729 only the printed order had them.
- A line whose product was deleted, or whose form was switched off, keeps its answers on the slip: they are read from `form_data` by `order_item_id`, as the printed order does.

## What does ShipWorks get for a present?
- The shipping form's answers as public notes, and since #18729 those of each product's form: "SKU (2): Label: answer", the number only for a line answered more than once (`pg_recipient_line_notes()`).
- The district stands before the city in `<City>` ("Kadıköy, İstanbul", `pg_recipient_city_line()`): the feed has no field of its own for it, and before #18729 it was left out.

## Which order does MailChimp call a present?
- `pg_own_recipient_mix()`: docs/memory/commerce/cart-own-recipient.md.

## What was read and is clean?
- No price on the packing slip, the carrier's label or the tracking page. The receiver's phone is on the label; every e-mail and text message goes to the buyer.
- Two presents in one order: each recipient has its own slip and its own note.
- Ordering again does not copy the note.

## What is left?
- The packing screen shows both since #18731: docs/memory/commerce/pick-pack-notes.md. The API's order carries the shipping form's answers on each shipment (#18732): docs/memory/api/api-order-shipment-answers.md.
- A present sent without naming the recipient is stored under "myself", so the receiver's address replaces the buyer's own in the address book. It needs a product choice, as does a "hide prices" option.

Tests: `tests/gift_for_another_test.php`. Related: docs/memory/commerce/order-several-addresses-hunt.md, docs/memory/commerce/shipworks-order-feed.md

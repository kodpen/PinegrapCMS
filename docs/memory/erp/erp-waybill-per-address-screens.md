---
name: erp-waybill-per-address-screens
description: The order's documents card (Delivery Note, e-Delivery Note) and New Delivery Note for several addresses or parts: a row each, "8 of 10 on a note", what is next
---

## What do the two delivery steps of the order's documents card show?
- One row for each address that has goods, with its notes, "8 of 10 on a note" or that it has none, and "n / m" addresses done. The step is done when no address has goods left on no note; the button and "Next" write the first that has.
- An address whose goods are all on pre-order and not out yet (the rule of To ship, `pg_preorder_address_waits_sql()`) comes after those that can go, with "Pre-order, ships from …" on its row (#23140); one that waits for a proof is last. Before, "Next" named it first while another address was ready. Its note waits for the goods: `erp-waybill-goods-not-in-shop.md`.
- An address nothing goes to has no row and does not count. An order with one address has a row once its goods are on two notes or partly on one; else it looks as before.
- An open note written for the whole order (`ship_to_id` 0) counts for all of it: the step is done with that one note until it is cancelled. A cancelled note frees its address.
- The e-Delivery Note step sends each note by itself and names those not sent. No driver sends them yet, so only `tests/erp_waybill_addresses_test.php` has seen that step run.

## Where is it in the code?
- `includes/erp/waybill_addresses.php`: `erp_waybill_addresses_read($order_id)` gives rows, missing and sent notes in the same few queries whatever the number of addresses; the steps, the card's rows and New Delivery Note's choice are drawn from it. The rule itself is only in `erp_waybill_order_deliveries()` and `erp_waybill_address_note()` (erp-waybill-per-address.md).
- An action of the card carries its record after a colon: `waybill:<ship_to_id>`, for the rest of an address `waybill:<ship_to_id>-<its last note's id>`, `ewaybill:<note id>`. A stale page names an address that has its note since, so it is refused instead of writing the next address's note.
- `erp_waybill_addresses_send()` holds a lock and reads the note again, so a second click sends nothing twice.

## How does New Delivery Note ask for the address?
- `add_erp_waybill.php?order_id=` or `?invoice_id=` of an order's invoice: several addresses with goods on no note are listed to choose from; the last one left opens filled without asking. `&ship_to_id=` names one; one with nothing left goes to its note, an unknown one goes back to the list with the reason. An invoice of several orders asks for the order first ([[invoice-several-orders-waybills]]).
- The form carries `ship_to_id`, and a refused save keeps it. After a save the note's page says how many addresses are left, with "Write the next one".

## Where does the answer of a card's step appear?
- On the card (`includes/erp/order_flow_answer.php`), above the steps, once: the page returns to `#erp_order_documents`, and at the page's top a refusal was out of sight (PR #18815).
- A refused New Delivery Note needs nothing of its own: a marked field is scrolled to with its sentence under it (a line's box keeps what was typed), and a refusal without a field opens the page at its top, where the message is.

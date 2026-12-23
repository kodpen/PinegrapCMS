---
name: erp-waybill-per-address-screens
description: The order's documents card (Delivery Note, e-Delivery Note) and New Delivery Note for an order of several addresses: a row each, n / m, the first missing one, the address asked
---

## What do the two delivery steps of the order's documents card show?
- One row for each address that has goods, with its note's number or that it is missing, and "n / m". The step is done when every one has its note; the button and "Next" write the first missing one.
- An address nothing goes to has no row and does not count. An order with one address looks and works as before.
- An open note written for the whole order (`ship_to_id` 0) counts for all of it: the step is done with that one note until it is cancelled. A cancelled note frees its address.
- The e-Delivery Note step sends each note by itself and names those not sent. No driver sends them yet, so only `tests/erp_waybill_addresses_test.php` has seen that step run.

## Where is it in the code?
- `includes/erp/waybill_addresses.php`: `erp_waybill_addresses_read($order_id)` gives rows, missing and sent notes in at most three queries, whatever the number of addresses; the steps, the card's rows and New Delivery Note's choice are drawn from it. The rule itself is only in `erp_waybill_order_deliveries()` and `erp_waybill_address_note()` (erp-waybill-per-address.md).
- An action of the card carries its record after a colon: `waybill:<ship_to_id>`, `ewaybill:<note id>`. A stale page names an address that has its note since, so it is refused instead of writing the next address's note.
- `erp_waybill_addresses_send()` holds a lock and reads the note again, so a second click sends nothing twice.

## How does New Delivery Note ask for the address?
- `add_erp_waybill.php?order_id=` or `?invoice_id=` of an order's invoice: several addresses without a note list them to choose from; the last one left opens filled without asking. `&ship_to_id=` names one; one that has its note goes to that note, an unknown one goes back to the list with the reason.
- The form carries `ship_to_id`, and a refused save keeps it. After a save the note's page says how many addresses are left, with "Write the next one".

## Where does the answer of a card's step appear?
- On the card (`includes/erp/order_flow_answer.php`), above the steps, once: the page returns to `#erp_order_documents`, and at the page's top a refusal was out of sight (PR #18815).
- A refused New Delivery Note needs nothing of its own: a marked field is scrolled to with its sentence under it, and a refusal without a field opens the page at its top, where the message is.

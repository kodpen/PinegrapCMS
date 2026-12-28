---
name: shipment-mail-still-to-come
description: The mail-merge field still_to_come of the "Order Shipped" and "Order Delivered" e-mails: what of the order has not left yet, how pieces, days and several addresses are written, when it is empty
module: shipping, install_first_day
---

## Why does an "Order Shipped" e-mail of a part shipment say what is still to come?
- `^^still_to_come^^` names the pieces of the order that have not left, "6 × Red wine (Pre-order, ships from May 1, 2027), 1 × Corkscrew", and is empty when nothing is left to send. So `[[...^^still_to_come^^...||...]]` drops out of an ordinary shipment.
- Before (#23108): one bottle of seven left and the customer read "Your order 1004 has been shipped." with nothing of the six that wait, while the order page said "Partially shipped".

## Which pieces does it name?
- What `pg_orders_units_to_send()` still has to send (`units-to-send.md`), of the whole order and not only of the addresses the e-mail is about. Pieces refunded before sending are not named; an order too old to know, a cancelled one and one not completed name none.
- Lines on an address alone: a gift card, a download or a donation is never on its way.
- An order that sends to several addresses says whose they are: "Ben Clark: 2 × Red wine; Ava Miller: 1 × Corkscrew". An address counts as in `shipment-mail-recipient-names.md`. A company that ships to thirty people address by address lists the others in each e-mail; the default text's line can be taken out.
- The day stands on a line sold on pre-order that still waits: the product's day now, so a day moved after the sale is said right.

## Which name and language are written?
- The line's name as the withdraw page writes it (`pg_withdrawal_line_names()`: the stored title, translated, with the date of an event), in the language the customer ordered in; a flow's value too, which is worded when the shipment is recorded.

## Where is it offered, and where not?
- The text a new installation gets, in every shipped language (`new-site-shipping-mail.md`); a text already on a site stays as it is.
- Add / Edit Campaign Profile's list under Action, and the start box of a flow started by "Order shipped" or "Order delivered" (`workspace/workspace-flows-shipment-start-values.md`). Never in a webhook: it may name a person.
- Tests: `tests/shipment_still_to_come_test.php`.

Related: docs/memory/commerce/shipment-mail-fields.md, docs/memory/commerce/parcel-carries-what-is-here.md

---
name: water-dealer-bottles-hunt
description: Bug hunt of a drinking water dealer with two vans (2026-12-28, #23099): the site order, the caller, the round on paper and a phone, bottles by place, a deposit given back
---

## Which story was walked?
- A dealer with two vans: orders on the site and at the van's till, the note for the driver, the round, less sent than ordered, a deposit returned as credit, bottles by place, a price rise with a basket open. On a sandbox, 1440 and 390 wide, Turkish, the changed screens in English too.
- What `water-delivery-hunt.md` walked (deposits credited before the payment, offices on account, the driver's till) was not walked again.

## What was fixed?
- My Account called the customer's phone "Ana İçerik" (the page's main content): `lang('Main')` in both templates. It says "Main Phone", as the profile form does.
- View Order headed the delivery form's answers with the field's stored name ("Driver note"), the printed order, packing slip, receipt and mail with the shop's question. All read `pg_form_data_label_sql()` and `pg_form_answer_question()` now.
- A pick wave on a phone: the units stood in the middle of the row, beside the picture; they keep the right edge.
- The built-in express order layout refused an order without an address type and did not mark it; it has its star.

## What read clean?
- One order's money, pieces, note and part of day on the receipt, its mail, View Order, Print Order, the packing slip and the Orders list. "Reorder" brings lines, address and phone, asks the day and the note again, and names a price that rose.
- The caller: Ctrl+K finds the order by the billing or the delivery phone with or without the leading area code, the contact by the mobile. A street finds nothing there.
- Pick wave and packing slip leave out units already sent and units returned unsent. A transfer to two vans, a counter sale, a return into a van: the places add up and Stock history names each.
- 1 bottle and 2 deposits back: 390 + 9 tax as store credit, the same on the return, View Order, Print Order and My Account.
- After the shop's last hour "Today" is not offered.

## What was left?
- A return refunded before the goods left, then the rest marked as shipped: the returned units are to be sent again (#23110, needs a decision).

## What does the software not offer?
- A deposit kind (it is a product of its own), a count of empties at a customer, a round sorted by street with the driver's note, a delivery order typed for a caller (`phone-order-hunt.md`). A counter sale takes from the default place, not from the van, by decision.

## What was not walked?
- A broken bottle, a renewal, a card at the door, many orders on one invoice (#20545), the credit limit at the door.
- On the starter design every site page is 433 wide on a 390 phone: the header does not fit. Its cause was not looked for.

Tests: `tests/water_dealer_bottles_hunt_test.php`.

Related: docs/memory/commerce/water-delivery-hunt.md, docs/memory/commerce/phone-order-hunt.md, docs/memory/commerce/units-to-send.md

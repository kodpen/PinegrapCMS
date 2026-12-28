---
name: bicycle-shop-hunt
description: Bug hunt of one week in a bicycle shop that sells, rents by the hour and repairs (2026-12-28, #22973): where the three meet, three faults fixed, what read clean, what was left
module: booking_resources, booking_agenda_rooms, booking_resource_take, contact_bookings, person_records
---

## Which week was walked?
- On a sandbox: three bikes as devices of one group, a service of one hour and one of three; one customer with two bikes, a third customer and a fourth who comes too late; a bike that breaks on the way; an early return; a deposit held in the ERP; her own bike in repair (a quote with pads and labour, its invoice) while the counter sells the last pads; a part of the deposit set against the invoice, the rest given back.

## What was fixed?
- A rental under way whose bike broke was offered no bike that had come back since it began (`ui/booking-agenda-rooms.md`).
- Two bikes rented for the same hours were two equal rows on the contact card (`contact-card-bookings.md`).
- Contact card, counter, Accounts list and quick look said "you owe" to a customer who owed the repair and had left a larger deposit (`erp-held-deposit-beside-balance.md`).

## What read clean?
- The last bike goes to one customer, the next is refused; a no-show's bike is free at once.
- Quote, invoice, a part of the deposit set against it and the rest given back: the balance, the receipt, the invoice, Aging, the dashboard and the till agree. A held deposit covers nothing until a person sets it against a document.
- An invoice for a part already gone leaves the stock at 0, and its move says that it changed nothing (`erp/erp-stock-undo.md`).

## What was left?
- A booking set to Done before its end keeps its bike busy until the end: #22991, needs a decision.
- An account's card in the Workspace prints the balance alone.
- A late return: a booking cannot be made longer, and its bike counts as free from its end on.
- A bike is a product in stock and a device to rent with no tie between the two: sold, it is switched off by hand.
- Not tried: a card payment, the pick-up message of a repair, the customer's own pages.

Related: docs/memory/commerce/rental-shop-hunt.md, docs/memory/erp/repair-workshop-hunt.md, docs/memory/erp/repair-counter-to-warranty-hunt.md, docs/memory/commerce/tennis-club-year-hunt.md

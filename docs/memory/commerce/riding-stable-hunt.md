---
name: riding-stable-hunt
description: Bug hunt of a riding stable (2026-12-29, #23186): lessons, a card of ten, livery, camp, show day, a helmet exchanged, a saddle on commission, helpers' tasks; one fault fixed, the rest read clean
---

## Which story was walked?
- A riding stable as its office, its instructor on a phone and a parent with two children, on a sandbox with the ERP on. The seams between bookings, event places, orders and invoices were walked; each feature was hunted alone before.

## What was fixed?
- A weekly task of the show day moved from Saturday to Sunday with the copies after it lost its last copy, and a short repeat ended at once: `workspace/task-repeat-moved-end.md`.

## Which lessons read clean?
- Private lessons, each with one instructor and one horse: the third at one hour is refused with two instructors; a move gives another horse for the one out of use; two customers who move to the same hour at the same moment get two different horses.
- Places in a weekly group lesson for two children on one account: one child's place returned gives one place back, voids that ticket alone, and a later move of the reservation carries one place, not two.
- An instructor (User role) at 390 px sees only their own lessons and is refused the door and the calendars.

## Does the card of ten lessons read clean?
- The card is a gift card. Two carts paying at the same moment with a balance of one lesson: one order is completed, the other goes back to the preview, the balance is 0 and the places are right.

## Does livery read clean?
- A monthly invoice with livery, feed, and farrier and vet marked as paid on the customer's behalf: the repeat writes each month once and stops at its end date; a receipt settles the right invoice; the late fee is counted from the days late.
- A customer who leaves in the middle of the month: a return invoice for half of the livery.

## Do the camp and the show day read clean?
- A full camp takes waiting requests; deleting it deletes them and names the orders that held places; a paid order that is cancelled says what must be sent back.
- Show entries sold in Create Order: the date is asked, four riders on two places left are refused, invoice and receipt are written. At the door (390 px, browser in Tokyo) times stay in the site's zone; check in and its undo keep the count.

## Do the counter, the saddle and the price rise read clean?
- A helmet exchanged at the counter for a dearer and a cheaper size: return, return invoice, money back, new sale; the same for a walk-in, cash, a named customer and an order on the account. Stock, till and accounts agree.
- A saddle sold on commission: purchase order to its owner, purchase invoice after the sale, livery owed by the same person counted against it, a buyer's return, a second sale. The account says what is owed at each step.
- Livery sold as a subscription, 400 raised to 440: the next charge under 14 days away stays 400 and the one after is 440; one 14 days or more away is 440. Two horses on one line double both. The charge itself was a stand-in.

## What was left?
- An order on the account returned whole keeps the "Unpaid" badge beside a net total of 0.
- Known limits, no faults: an event place takes no instructor or horse; no limit of hours a day for a horse; no waiting list for a booked hour; no button that calls off a whole day; a repeating invoice keeps its price when the product's price changes; Create Order does not fill in a product's form, so a show entry sold there has no rider's name at the door.

## What was not walked?
- The camp's deposit through a gateway, a renewal charged by a real payment service, and sent mails.

Related: docs/memory/commerce/clothing-shop-exchanges-hunt.md, docs/memory/commerce/consignment-sale-hunt.md, docs/memory/commerce/subscription-price-rise-hunt.md

---
name: riding-stable-hunt
description: Bug hunt of a riding stable (2026-12-28, #23186): lessons with instructor and horse, a card of ten, livery, a camp, a show day; no fault found; what read clean, known limits, not walked
---

## Which story was walked?
- A riding stable as its office, its instructor on a phone and a parent with two children, on a sandbox with the ERP on. The seams between bookings, event places, orders and invoices were walked; each feature was hunted alone before. No fault was found and no code was changed.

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

## What was left?
- Known limits, no faults: an event place takes no instructor or horse; no limit of hours a day for a horse; no waiting list for a booked hour; no button that calls off a whole day; a repeating invoice keeps its price when the product's price changes; Create Order does not fill in a product's form, so a show entry sold there has no rider's name at the door.

## What was not walked?
- Camp deposit through a gateway, sent mails, an exchange at the counter, a saddle on commission, helpers' tasks in the Workspace, a price rise of a shop subscription: each has its own hunt or memory file.

Related: docs/memory/commerce/clothing-shop-exchanges-hunt.md, docs/memory/commerce/consignment-sale-hunt.md, docs/memory/commerce/subscription-price-rise-hunt.md

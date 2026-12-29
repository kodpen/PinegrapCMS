---
name: car-park-months-hunt
description: Bug hunt of a car park that rents places by the month (2026-12-28): forty places as a subscription, a firm on account, a changed plate, a refused card, a year given back, a deposit; clean, left
---

## Which story was walked?
- A car park sells forty places as a monthly subscription with a set number to sell and asks the car's plate as text on the line. A firm takes five places, a tenant changes the car, a card is refused, a price rises, a year paid at once is ended after four months, a remote control has a deposit.
- Run on a sandbox with the ERP and a made-up payment answer; no service was called.

## What was fixed?
- Nothing: the money agreed at every seam. The two faults are about a changed plate and stand in files other steps are changing: issues #23095 and #23096.

## What was run and read clean?
- A changed plate, or five places made three: quote, confirmation, charge, order, automatic invoice and form answers agree, with prices 99.99, 33.33 and 7.77, taxes 20, 18.5 and 8.875 %, tax on top and tax inside.
- Refused card: four tries (day 0, 1, 3, 7), then `past_due` and `ended`, a mail each time; nothing is charged later.
- Price rise with a notice: a plate-only change keeps the told amount and day; fewer places take the new price at the next charge, as decided (`decisions-made-product-437.md`).
- A firm on invoice: return of one place, statement, aging and overdue agree; 30.00 kept of a 250.00 deposit, giving back more than the rest is refused.
- A year of 1,320.00, eight months given back: till, credit note, tax and statement agree. Quantity keeps four decimals, so 8/12 is 0.6667 and gives 880.04, not 880.00.
- A renewal of a sold out product is charged and takes no stock below zero.
- Data export and erasure hold a changed subscription's answers.

## What was read only?
- Repeating invoices from the 31st, the overdue mail, the waiting list's mail, bookings over midnight and a clock change, the last place sold twice: earlier hunts hold them (`erp-recurring-returns-hunt.md`, `erp-overdue-hunt.md`, `back-in-stock-notices.md`, `bookings-clock-change-hunt.md`, `two-buyers-same-moment-hunt.md`). Nothing at this story's seams spoke against them.
- What an application or the assistant reads of an order: `GET /orders/{id}` carries the answers of each line.

## What was left?
- #23095: after a change of the plate the subscription's page says only that the answers were changed, never the new plate.
- #23096: "Edit the answers" on a renewal order holds for that order; the next renewal carries the earlier plate and nothing says so.
- Missing features, no faults: an invoice line names the product and not the plate; the orders list does not search in form answers.
- A leaving tenant gives no place back and each renewal takes stock as any order (`subscriptions-decisions.md`): the shop keeps the number to sell by hand.

## What misleads a sandbox run?
- A renewal run with a clock in the future writes its order and invoice but no automatic receipt: a till movement may not be dated after today, and the site log says so.

Related: docs/memory/erp/self-storage-year-hunt.md, docs/memory/commerce/subscriptions-hunt.md, docs/memory/commerce/subscriptions-change.md, docs/memory/workflow/bug-hunt.md

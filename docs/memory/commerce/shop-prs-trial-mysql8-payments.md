---
name: shop-prs-trial-mysql8-payments
description: Trial before the 2026.11.0 release, MySQL 8.0.46, part two (2026-12-26): five starter checkout layouts with a pretend PayPal, on-account payment, refused renewals
---

Part one (returns, form fees, erasure mail, yen prices, e-mail preferences):
`shop-prs-trial-mysql8.md`. Part three (the Orders list, what was mended, what was
not tried): `shop-prs-trial-mysql8-orders.md`.

## Did the five starter checkout layouts stand (#21166)?
- Yes, with PayPal Checkout against a pretend service: express order, quote, donation, checkout preview, order preview. Cancelled: "The payment was cancelled.", the order stays incomplete, no mail. Paid on the second try: one order, one capture of the order's total, one receipt to the buyer and one to the shop. (confirmed 1, 2026-12-26)
- Return opened twice and PayPal's message sent twice: the receipt again, nothing new.
- Sums added by hand: 299.95 + 147.00 shipping + 24.75 tax = 471.70.

## What if the reply never comes?
- Approved at PayPal, never back, then paid offline: one offline order, nothing captured. Paid again at PayPal: one capture; the first return opened late takes nothing.
- The capture's answer lost: "No answer came from the payment service, so your payment may have been taken. Please do not pay again…". PayPal's message completes the order. Pressing pay again completes it with the capture already made: one capture, and the late message changes nothing.

## Does "Put it on my account" stand on all five?
- Yes: stored as Offline Payment with `erp_on_account` 1 and the account, unpaid; receipt page and mail say "Put it on my account" ("Cari hesabıma yaz" under `/tr/`).
- The limit holds to the cent: 1,400.00 less 324.69 owed less 1,022.53 waiting orders = "$52.78 of it is available", refused on the next 471.70. The invoice from View Order raised the balance by 471.70.

## Did a refused renewal stand (#20996)?
- Yes, with a sandbox card driver of mode `store` and a pretend clock over five months. No, then yes: past due, retry the next day, paid; the next date stays on the series (26th), not on the retry's day. Four refusals (after 1, 3 and 7 days) end it.
- Each paid renewal: one order 79.95 + 6.60 = 86.55, one line with its schedule, one receipt, one invoice of its own day when invoices are issued on payment.
- Answer lost: held; the next run asks the service first. Nothing taken: charged under the same reference. Taken: booked under the service's number, not charged again.
- Refused, renewed: one mail each with the right amount, next date and card link. They go only when the shop has a campaign for the action; without one only the receipt goes.
- The designed product page's renewal sentence follows the picked variant (on for the recurring one, off for the others, English and Turkish).

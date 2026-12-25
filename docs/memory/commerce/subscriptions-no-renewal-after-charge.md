---
name: subscriptions-no-renewal-after-charge
description: A paid order whose subscription will not renew (Stripe classic, iyzico without stored-card renewals, a profile the service did not make): who is told and how it is decided
module: order_receipt_notes, legacy_recurring_profile, subscriptions
---

## Which paid orders are told that their subscription will not renew?
- One whose card a known service charged, with a line sold on a schedule that has a payment to come, no subscription row and no recurring profile (PR #20298). Stripe (classic) and iyzico with stored-card renewals off. Before, only an order that charged nothing was told.
- The buyer reads it on the receipt page, in its plain text and in the e-mail; the shop gets the bell "No renewal #…", one log line and the notice on View Order (`order-receipt-membership-and-renewal.md`).

## Which service is asked?
- The one that charged the order, never the gateway of now: `orders.payment_driver`, else an id `ch_` (Stripe classic) or `pi_` (`pg_order_receipt_charge_renews_nothing()`, `payment-provider-of-order.md`). Not known: nothing is said.
- While the order is placed its subscription row is not made yet, so the service's recurring mode answers. Afterwards the missing row does: iyzico's switch turned on or off later changes nothing on an old order.

## Which orders are not told?
- A line whose only payment was the order (`pg_order_receipt_lines_to_renew()`); a line with one payment that starts later is told, as that payment is still to come.
- A subscription row in any status, a profile id, a renewal's own order (`renewed` event), a line returned in full, a product that became a subscription after the order (no `recurring_payment_period`).
- A bank transfer or offline payment, a card with no gateway, a counter sale: the shop collects each payment by hand and nothing is said.
- Orders of the older gateways and iyzico orders from before `payment_driver`: nothing on the order says whether a profile was made.

## Is an old order told again?
- No. The bell and the log line are written only by the request that completes the order (`pg_order_complete()`); opening the receipt or View Order writes nothing.

## Known limit
- Stripe or iyzico took the payment in store mode but gave no card to keep: the receipt page and View Order say it, the e-mail and the bell do not, as the row is made after them.

## What when an older gateway makes no recurring profile?
- Authorize.Net, ClearCommerce, First Data, PayPal Payflow Pro, PayPal Payments Pro and Sage are each asked for a profile of their own after the order; iyzico and Stripe (classic) are asked for none.
- `pg_recurring_profile_answer()` (`includes/fn/legacy_recurring_profile.php`) reads the answer: `made`, `refused`, or `unclear` (no answer, or one that cannot be read). Before, only Sage's was read.
- Not made: one log line and one e-mail to the shop with the order number, the product, the service's words and that the order keeps only the last four digits. `unclear` asks to look in the service's control panel first, as a second profile would charge twice. The order stands; the line gets no profile.
- Neither the receipt nor View Order says it: the line has no column for a refused profile, and only PayPal Payments Pro's id is kept, as `recurring_payment_job.php` asks PayPal about every id it finds.

## Can a secret reach the log or the mail?
- `pg_recurring_profile_clean()` takes out the card number, security code, passwords and keys in every form a request carries them, any run of 13 digits or more, the values of the request's secret fields and all markup; 300 characters at most.

Tests: `tests/legacy_recurring_profile_test.php` runs the checkout's own recurring part with a stand-in for each service; `tests/order_receipt_notes_test.php`. No real service was asked.
Related: docs/memory/commerce/subscriptions-overview.md, docs/memory/commerce/card-kept-by-order.md

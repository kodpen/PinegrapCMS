---
name: decisions-made-product-491
description: Decisions made, product part 491 (2026-12-31, owner poll 13769): the six frozen card gateways get the guard against a second charge after an unanswered one, lines in two branches of each
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-490.md`.

## May the frozen gateways be touched to stop a second charge? (owner, 2026-12-31, poll 13769)
- The freeze: Owner (2026-10-19), Authorize.Net, First Data, ClearCommerce, Payflow Pro, PayPal Payments Pro and Sage stay exactly where they are in `submit_order.php` and `recurring_payment_job.php`, no refactor, no removal (`commerce/payment-driver-layer-decisions.md`).
- How it came up: where the payment service does not answer, the checkout shows an ordinary connection error. The first charge may have been taken, and a second try charges again. These gateways have no question for what became of a payment, and each failure branch ends inside the gateway's own block, so a guard needs lines there.
- The ways offered: the guard before the cut (recommended); the six stay as they are and only the paths not frozen get it; the guard after the cut.
- Owner: "Eklensin, kesimden önce".
- Decided: an order whose charge nobody answered starts no new charge, and staff are alerted. A person who has looked at the provider's own screen lifts the hold with a button on the order's screen; then the customer can pay again. No door completes such an order by hand.
- The bound on the six (architect, 2026-12-31): lines in two places of each and nothing else. Where no answer came the hold stays and the stock hold is not released; where the service refused, the hold is lifted. The request sent, its field names, the order of the code and the error sentences do not change; nothing is moved, joined or tidied. The PR counts the lines added to each gateway and names a gateway it could not try.
- The freeze stands for everything else. The classic Stripe path and PayPal Express Checkout were never on that list and get the same guard.
- Running sites: after a charge nobody answered the customer waits for the shop; before, a second try could take the money twice.

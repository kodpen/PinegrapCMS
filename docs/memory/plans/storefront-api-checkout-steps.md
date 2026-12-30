---
name: storefront-api-checkout-steps
description: Step SF5 of the storefront API plan cut in four (SF5a-SF5d): what each builds, the gate between SF5a and SF5b, how an API order completes, the address a shopper comes back to
---

## How is SF5 cut?
- Done: SF5a #22043, SF5b #22218
- SF5a (M, about 900 lines, mostly moved): the input split of `submit_order()`. It changes nothing a buyer meets; measured against recorded purchases and refusals, row by row.
- SF5b (M, about 750) after it: confirm, for an offline payment and for nothing due.
- SF5c in three (Architect, 2026-12-27): the allowed return addresses in the application's settings with their refusals; Stripe's own fields (landed 2026-12-29); PayTR (not begun). A service lands not offered to an application: the list leaves it out, confirm refuses it, the switch stands in the code. A small PR offers it, and no version goes out with it offered before one round on the trial site in the service's test mode, paid by a person.
- Owner (2026-12-29, `workflow/decisions-made-product-472.md`): Stripe is tried before 2026.11.0 is cut and goes out offered if the round is clean; PayPal, iyzico and PayTR stay not offered in that version.
- The trial site needs Stripe's test keys and a PayTR test merchant with its message address set there; who enters them, and when, is the owner's. A service that limits the host stays not offered.
- SF5d (S, about 450): PayPal and iyzico's own page. No table: the service's order or page token stands in `orders.transaction_id`, the sum in `orders.total`, and the site asks the service from the order's row alone. Landed 2026-12-29, neither offered and neither tried against the real service; what is owed before each is offered: `workflow/decisions-made-product-472.md`.

## What is the gate?
- SF5a lands at the head of a train. SF5b is given out only after the test expert walked the website's checkout on the trial site again; a difference takes SF5a back out.
- The walk before SF5a (2026-12-27): five roads end to end and the refusals, kept for the comparison.

## How does an API order complete?
- Through `pg_order_complete_from_payment()`, as the website's order. A checkout page's own hook code does not run for it; the API description and the description of the scope `storefront:checkout` say so.
- The receipt is plain. No account is made unless a line grants a folder.
- Confirm takes `total`; a lower total refuses as a higher one does. Cash on delivery with a texted code is not offered.

## Where does the shopper come back to?
- Architect (2026-12-27): only an https address on a host written beforehand in the application's settings by the person who grants `storefront:checkout`; without one, the site's own order page. A stolen key could otherwise send a buyer from a real payment to any page.
- The host is matched whole, an address with a user name in it is refused, the path is the application's. It travels signed in the return address given to the service and is stored nowhere; the list of hosts is kept without a column.
- On the return only the service's own answer (order, sum, currency) decides, never the address.

Related: docs/memory/plans/storefront-api-agentic-commerce.md, docs/memory/plans/storefront-api-routes-checkout.md
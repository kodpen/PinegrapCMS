---
name: decisions-made-product-472
description: Decisions made, product part 472 (2026-12-29): Stripe over the storefront API is tried before 2026.11.0 is cut; PayPal, iyzico and PayTR stay not offered; product groups in Visitors' Content tab
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-471.md`.

## Is paying by card over the storefront API offered in 2026.11.0? (owner, 2026-12-29, poll 656)
- Owner (2026-12-29): "Stripe kesimden önce denensin". Stripe is tried on the trial site before the version is cut and goes out offered if the round is clean; not clean or not made, it goes out not offered. PayPal, iyzico and PayTR stay not offered in 2026.11.0.
- Asked because an application could complete only an order paid offline or with nothing due: the architect's rule of 2026-12-27 lets no service be offered before a person paid a round in its test mode. The recommendation was to ship all not offered; he chose the try.

## How is the round made? (architect, 2026-12-29)
- The PR that offers Stripe lands before the round: the trial site runs `development` and the switch stands in the code (`api/api-storefront-payment-services.md`). What waits is the version: it is not cut while Stripe is offered and the round is not clean; a one-line PR empties the list again.
- Four payments, each paid by a person: a plain card; a card with 3-D Secure, back to the application's address; a declined card; an order completed by the signed message with no return. Each leaves one order and one charge with the right total and payment id; a declined one leaves the cart free.
- The API offers the card way only while the site's card gateway is Stripe: the owner alone switches the trial site's gateway for the round and back.
- The round's application is a stand-in on another host with an ordinary key and a listed https host. It listens on its own computer alone, answers nothing without a passphrase, and keeps key and passphrase in the environment. Where it gets no name, a test key's return to `localhost` stands in, and the list comparison stays untried.

## What is owed before PayPal or iyzico is offered? (architect, 2026-12-29)
- SF5d landed with neither tried against the real service, built against a local stand-in alone. The plan's "tried before it is labelled" moved to before the PR that offers each.
- One round in the service's test mode, paid by a person: iyzico's real message back to the site over https, PayPal's sandbox.
- An order paid on iyzico's page whose shopper never comes back is completed by nothing on this path: that path first.
- The base currency changed while the shopper is at PayPal: a named refusal and a freed cart, with a test.

## Where do product groups stand in Visitors' Content tab? (architect, 2026-12-29)
- Under the kind Products of the records table, ranked among the products by views, second line "Product group". A group is the shop's catalogue and shows only with `ECOMMERCE`; under Pages it would read as a part of the total of the page that shows it, which is never summed from its records.
- The kind choice stays four, as on the sheet; the four rising and falling cards take no group; the export names the kind in a column of its own.

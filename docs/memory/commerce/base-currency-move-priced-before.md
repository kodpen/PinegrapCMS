---
name: base-currency-move-priced-before
description: Orders priced before a base currency move and completed after it (BC2c, #18671): the rate a market's order keeps, an order preview sent after the move, a renewal confirmed late, what is left
module: base_move_in_flight
---

## What rate does a market's order in a third currency get when it completes around the move?
Decision: `workflow/decisions-made-product-298.md`. `pg_base_move_market_sealed()` (pure) answers:

| Its rate was | Rate at completion |
|---|---|
| sealed against the old base, and the order still has exactly that rate | times the move's, by the job's rule (`pg_base_move_order_values()`) |
| sealed against the new base, or written again by the job | kept |
| anything else | 0 (not known) and a Site Log line that names the order |

- No date tells it. `pg_market_cart_seal()` notes the base and the rate: in the session (`sealed_rate`) and, when the visitor leaves for a payment page, in the JSON of `orders.legal_acceptance` (`sealed`), as a service's message has no session. The note is empty when the base or the rate changed while the request ran.
- An order dated up to the move's second is dated one second after it: the job would take it for an old one and multiply again. While the new base is not written yet it is dated the move's second instead and left to the job, as the move may be given up.
- A request of the old base spends the order's cards at the rate its checkout read (`pg_base_move_completed()`), not at the one it just wrote; a visitor back from a payment page has them read at the new one.
- The commission and the visit's total are in the new base. With a rate of 0 both are 0.

## What happens to an order preview or express order opened before the move and sent after it?
- No payment is asked: the cart is priced again, shipping included, and the page comes back with a sentence; the next submit goes through.
- `orders` has no moment of the last pricing. The session notes the base the cart was last priced in as a whole (`cart_base`); without a note only a cart begun after the whole move counts as new. Never a form field.
- `pg_market_cart_sync()` prices it again on any page that prices the cart; `submit_order()` asks `pg_base_move_cart_confirm()` before the payment. A customer who saw the new amounts on another page confirms once more too.
- A shop that never moved: one small read a cart, then none.

## And a renewal the payment service confirms later?
- While the profiles are not converted the message is answered 503 before anything is written, so the service sends it again; a charge of the daily job is skipped and stays due.

## What is left?
- A form's fee and a booking's deposit (`pg_form_payment_charge()`, `pg_booking_pay_charge()`): their order is written before the payment step and has no cart to price again. A step left open over the move asks the old figure in the new base.
- A donation line keeps its figure when the cart is priced again: the catalogue's part converts it (`base-currency-move-catalogue.md`). The page shows the figure it charges.
- An order without a market, paid partly by a gift card, whose visitor returns before the job reached its cart: the card is read in the new base, the order in the old.
- A referral's smallest order is compared in the old base with a market's order already in the new, in a request of the old base.

Tests: `tests/base_move_in_flight_test.php`, `tests/subscriptions_renewal_test.php`.

Related: docs/memory/commerce/base-currency-move-in-flight.md, docs/memory/commerce/base-currency-move-balances.md

---
name: decisions-made-product-298
description: Decisions made, product part 298 (2026-12-23, architect): a recurring payment's end closes the membership; a base currency move's market rate, order preview and card rounding
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-297.md`.

## What does a recurring payment's end do to the membership? (architect, 2026-12-23)
- With the product's "Expire Membership" on, the membership is closed, not shortened by the days the line sold: the setting says so (`platform/recurring-payment-job-hunt.md`).
- Every contact of the member number whose end is today or later is closed: also for a product that sells no days, for days another order or staff gave, and for an end other than the buyer's.
- The buyer's own record is closed with no end date too, as `recurring_payment_job.php` always did. Another contact of the number with no end date is not touched; one already ended keeps its date.
- Closing is the order cancel's closing of an end in the past (`commerce/order-cancel-membership-days.md`): the end is yesterday, the member id stays, the contact leaves the membership group at once. Who is closed comes from one pure function.

## What rate does a market's order in a third currency keep when it completes around a move? (architect, 2026-12-23)
- Its `charged_rate` times the move's rate only when it was surely sealed against the old base; a pure function of the job decides. Never multiplied twice.
- It keeps its rate when the job sealed the cart again or its payment began after the new base was saved.
- When it cannot be told: rate 0 (not known) and a Site Log line that names the order.
- "Surely" is a mark: the checkout notes the base and the sealed rate in `orders.legal_acceptance` in the write that sends the visitor to pay. The rate is multiplied only when the mark names the old base and the line still holds exactly that rate, compared as text. A missing, broken or erased mark cannot be told. It reaches no kept document and no API.

## What happens to an order preview opened before a move and sent after it? (architect, 2026-12-23)
- No payment is asked for a cart whose figures were written under another base: the cart is priced again and the preview shown again with one sentence; the customer confirms again.
- The server decides, never from a form field: the session notes the base and the move record's moment (`pg_base_move_read()`) the cart was last priced whole under; if either differs today, it is priced again. Without a note the cart's start is held against the move's record; when unsure it is priced again. It holds after the move too; no moment of the last pricing is stored.

## Does a converted gift card or store credit short by the conversion's rounding leave the order unpaid? (architect, 2026-12-23)
- No, when all four hold; the order then counts as paid: `gift_card_short` 0, the applied amount is the asked one, the card's history notes what was taken and the difference, no "Gift card error" mail.
  1. The order was priced before the move.
  2. The balance is one the move converted (not Givex).
  3. After this use the card cannot pay one more minor unit of the order's currency: what is left is less than that unit at the move's recorded rate. The card gives that rest too and goes to 0.
  4. The shortfall is at most one `pg_currency_minor_step()` of the new base, turned into the order's currency at the move's rate and rounded up.
- An order that asked only part of the card is not touched. A card that is short by more waits for payment as `commerce/gift-card-short-awaiting-payment.md` says (schema decision 69).
- Why 3 is not "the card is emptied": at a rate above 1 it never is. At 41.375 a 10.01 card becomes 414.16, pays 10.00 of an order of 10.01 and keeps 0.41.

Related: docs/memory/commerce/base-currency-move-in-flight.md, docs/memory/commerce/base-currency-move-balances.md, docs/memory/commerce/base-currency-move-rules.md

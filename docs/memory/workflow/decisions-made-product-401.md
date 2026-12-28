---
name: decisions-made-product-401
description: Decisions made, product part 401 (2026-12-26, architect): an exchange's papers and affiliate, an order sent again, a fee form's campaign, completing a submission asks a person, a typed 1.085
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-400.md`.

## Which papers does an exchange get? (architect, 2026-12-26)
- Two full papers: the return invoice of the old order with its tax, and a full invoice of the new order at its own day's tax. What the return paid is a means of payment, never a discount, and makes no till movement; it never goes back through a payment provider.
- The wait for a difference the buyer owes uses `orders.gift_card_short`, its reason read through one function.

## Who earns the commission of an exchanged sale? (architect, 2026-12-26)
- The exchange order carries the first order's affiliate, whatever referral the visitor holds then. The commission is worked out on the exchange order's goods by the site's rule; what the return took back stays taken back. So the affiliate ends with the commission of what the buyer kept.
- An order sent again earns none. A friend's reward is untouched: it is taken back only by money refunded.

## What does an order sent again at no price get? (architect, 2026-12-26)
- No invoice by itself: it is kept out with the reason `sent_again`, and "Issue the Invoice" stays for the hand. Its cost is counted once, from what the delivery took from stock, in a line of its own, "Goods sent again".

## When does a campaign on "custom form submitted" start on a form with a fee? (architect, 2026-12-26)
- When the record is marked paid, once; delays count from the payment; a record deleted unpaid never starts it. `form.submitted` is still announced at the send; a profile turned into a flow starts on `form.paid`, and one on a form whose fee may come to nothing is not converted.

## Who completes a submitted form? (architect, 2026-12-26)
- A person: completing a submission is tier 3 always, as it writes to people. A flow's change box asks in its channel; a scheduled action leaves one waiting request for who set it up, one at a time.
- "Back to incomplete" writes to nobody: it asks in an assistant's job, and a flow box or a scheduled action that does it runs as before.

## How is "1.085" read in a box that takes a fine price? (architect, 2026-12-26)
- By the site's marks, as `commerce/typed-price-one-reading.md` has it: the grouping mark groups, so it is 1,085.00 on a site with a decimal comma. Nothing is refused for this shape.
- The box writes the figure out as it was read when it is left, and for this one shape a line under it says how it was read and how to write the fraction. The shop's price boxes are unchanged: they refuse a third decimal.
- An ERP line's `unit_price` through the API: sent alone and equal to the rounded stored price it keeps the exact one; any other value is a new price. The answer gives `unit_price_exact`.

Related: docs/memory/commerce/order-exchanges-scope.md, docs/memory/commerce/typed-price-one-reading.md, docs/memory/designer/custom-form-payment.md, docs/memory/workspace/agent-risk-tiers.md

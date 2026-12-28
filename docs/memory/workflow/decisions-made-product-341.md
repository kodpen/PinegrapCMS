---
name: decisions-made-product-341
description: Decisions made, product part 341 (2026-12-25, polls 488 to 491 and 493), owner: a scheduled campaign's recipients, withdrawal online, exchanges, the credit limit at the counter, proofs
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-340.md`.

## Who gets a scheduled campaign sent to a group that rules fill? (owner, 2026-12-25, agent channel poll 488, message 7691)
- Who meets the rule at the moment of the send. The list is picked again when the send starts: who left the rule is dropped, who entered it is added, each under the opt-in, suppression and hold rules of that moment.
- The schedule screen and the campaign's summary say so and show today's count as an estimate; a sent campaign shows its real count. A fixed list is unchanged.

## How does the online withdrawal function of EU law come? (owner, 2026-12-25, poll 489, message 7704)
- Built whole, behind a switch that starts off on running and new sites; System Status tells a shop in the EU to turn it on. Nothing changes by itself on a running site.
- Not chosen: on by itself for a shop that sells to the EU. Start file: `commerce/withdrawal-online.md`; what is stored: `decisions-made-schema-108.md`.

## Do exchanges and orders sent again come? (owner, 2026-12-25, poll 490, message 7705)
- Yes, all three, in this order: the buyer's wish for another size or colour on the return form; a linked order the return pays, the old order's lines untouched; an order staff send again at no price with a reason.
- This widens the returns' scope of 2026-10-19, which had left exchanges out. Built: `commerce/order-exchanges-scope.md`.

## Is a counter sale past the customer's credit limit stopped? (owner, 2026-12-25, poll 491, message 7719)
- The setting "A sale past a customer's credit limit" gets a second row for a counter sale and an order over the API, with a warning or a refusal; it starts at the warning on running and new sites, so no sale that went through is stopped by an update.
- Refused: stopped before the order is claimed, the API answers 422 `credit_limit`. The first row keeps its meaning (invoices typed in the ERP); an order's invoice is never held back.
- Architect, the same day: the warning itself is for everybody at the counter, weighed on what stays owed only, before the sale is completed.

## Does an order line get a proof flow? (owner, 2026-12-25, poll 493)
- Yes: a proof per order line with versions, approved or sent back for changes by a signed link with no sign-in, who and when, an order that waits and is not shipped, a reminder, a mark on the product, the API, MCP and flow events.
- Start file: `commerce/order-line-proofs.md`; what is stored: `decisions-made-schema-109.md`.

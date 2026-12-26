---
name: decisions-made-product-350
description: Decisions made, product part 350 (2026-12-25, architect): an API route for corrected form answers, a text to a counter buyer, a zero-class product abroad, refusals kept for good
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-349.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Can the API correct the form answers of an order line? (architect, 2026-12-25, #20384)
- Yes, with the panel's screen: `POST /orders/{id}/answers` (`orders:write`, `dry_run`) and the MCP tool, through the panel's own function. 409 once the piece has left or the answer changed meanwhile, 422 for a refused value, a file or a signature.
- The trail names the application. `was` (the text the caller read) is optional; without it the answer says that nothing was compared.

## May a counter sale's buyer get a text about their booking? (architect, 2026-12-25, #20397)
- Yes, one exception to the rule of 2026-12-24 (`commerce/counter-sale-buyer-phone.md`): the notice that a booked date moved or was cancelled, sent by staff's "Notify the people who reserved", where the site already sends an order's notices by SMS.
- A reminder, a survey, a flow's SMS box and a campaign still leave a counter sale out. Marketing consent is neither read nor written by it.

## What is taken out of a zero-class product's price for a buyer abroad? (architect, 2026-12-25, #20328, #20398)
- The rate the product itself carries for a buyer at home, never the home zone's rate as such; where the class is 0 at home too, nothing. Shipping goes by the buyer, not by a line. Plan `shop-prices-with-tax`.
- Not built: an order of zero-rated goods alone carrying its shipping at the goods' rate. A question for the owner.

## How does a refusal outlive the audit trail? (architect, 2026-12-25, after #20386)
- Staff's answer on a contact, in the panel and by the API, writes a `consent_log` row with a source of its own; `customer.consent_changed` is announced with that source.
- An erasure a person asked for writes, for each address and number it removes, a refused row with the token alone; no webhook. An erasure by a retention rule writes none.
- A data step writes the rows for the answers and erasures the trail still holds. Why: the trail keeps two years by default, `consent_log` keeps a person's newest answer for good (`core/privacy-log-retention.md`).

Related: docs/memory/workflow/decisions-made-product-349.md, docs/memory/core/privacy-log-retention.md

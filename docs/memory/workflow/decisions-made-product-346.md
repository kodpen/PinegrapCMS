---
name: decisions-made-product-346
description: Decisions made, product part 346 (2026-12-25, architect): a quote's guest page, ERP receipts, a request typed for a customer, Profit and loss without a cost, a counter sale paid now
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-345.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## What can a customer do on a quote's guest page besides accepting? (architect, 2026-12-25)
- The page names whom to write to, and has "Decline" (the quote becomes `rejected`, a note is optional) and "Ask for a change" (a note is required, the quote stays open and its owner is told).
- The customer's note is kept apart from `erp_quotes.notes`, which is printed on the quote.

## Can every ERP receipt be printed and mailed? (architect, 2026-12-25)
- Yes, a receipt for each one, in the shop's document look. A receipt number series, if one is needed, is asked of the architect first.

## Can staff type a support request for a customer? (architect, 2026-12-25)
- Yes: a "For customer" box on the request staff type. The tie counts as confirmed; the account reads the request in My Account once its address is proven (`decisions-made-product-345.md`).

## What does Profit and loss count for a product without a cost? (architect, 2026-12-25)
- A product that neither ships nor tracks stock and has no cost counts 0 and carries no "cost missing" mark; one plain line under the table says so.

## What does a counter sale paid now show, and how is it taken back? (architect, 2026-12-25, #20359)
- The buyer's order page shows the step "Payment Received". View Order and Print Order say "Paid at the counter" with the pill "Payment to record" while the invoice is open, never "Unpaid". Nothing is added to the invoice's printed text.
- A cancelled receipt or a bounced cheque sets `orders.paid_at` back to 0 for a counter sale. On "Counter payments to record" a manager's move "The money was not taken" does the same where no receipt exists.
- The rest of the counter's rule: `decisions-made-product-344.md`.

Related: docs/memory/workflow/decisions-made-product-344.md, docs/memory/workflow/decisions-made-product-345.md

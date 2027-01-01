---
name: decisions-made-product-373
description: Decisions made, product part 373 (2026-12-25, architect): a return on a part-paid or unpaid order, a purchase returned whole, a supplier feed's stock in the books, where a quote is e-mailed
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-372.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## How much does a return give back on an order paid in part? (architect, 2026-12-25, #20688)
- At most what was received less what is still owed for the goods the customer keeps, never below 0. One function gives the figure to the return's card, `pg_return_refund_plan()` and the API.
- A counter sale follows the same rule; `pg_return_counter_received()` becomes a caller of that function.
- A cancelled order with a deposit owes the deposit back in full, and staff are told on the order.

## What does a return show while the order's payment is not recorded? (architect, 2026-12-25, #20697)
- The date and the overdue bell stay: the row may be a cash on delivery order whose money the courier holds. In place of "Refund due by" and "refund overdue" staff read "Payment not recorded: check it, then refund or close the return", on View Return, the Returns list and the reminder.
- The API keeps the date and adds a flag. The customer's order page shows no date until a payment is recorded.

## What does a purchase returned whole do to the average cost? (architect, 2026-12-25, #20692)
- Its part leaves the average with the last returned piece, as a cancelled purchase's does. The last purchase price stays the hint for the next purchase and is never a cost.
- A sale of a product with no average reads "cost not known" in the profit figures, never 0.

## Is a supplier feed's stock the shop's in the books? (architect, 2026-12-25, #20731)
- No, as far as it is the supplier's. Architect (2027-01-01, #24294): while a product follows a feed's item that writes its count, only the units at the default stock location are the supplier's and worth nothing; those at every other location are the shop's own. Without locations, or with one, that is the whole count. The stock value screen and the accountant's package say how many products have such units and open their list.
- One function answers how many units are the supplier's; every reader of a count as the shop's goods asks it (`erp/erp-stock-supplier-own-units.md`).
- The average cost is taken over what was bought and is unsold by the documents (never below 0) or, architect (2027-01-01), over the units at the other locations when they are more; never over the feed's count. Averages stored too low are not rewritten: the next purchase sets them anew.
- When the product no longer follows a feed, its whole count is the shop's again.

## Which address does a quote or a purchase order go to? (architect, 2026-12-25, #20699)
- The account's main address first, the Invoice e-mail address only when there is no other; so for every ERP paper that is no invoice, from one function. Before, the invoice address came first and a link to sign went to an accounts department.
- Staff see the address on the card before sending. An API call without an address changes; the upgrade notes and the API reference say so.

## How does Stock Planning read the weeks after a closed season? (architect, 2026-12-25, #20704)
- Both windows are read as units per day in stock, as the speed is by the owner's rule of poll 163 (`erp/erp-stock-planning.md`). Inside the coming window a day without stock is left out when the product came back later in it; the days after its last day in stock stay counted, so the end of a season falls as #20701 left it.
- A window with fewer than 7 days in stock gives no season (factor 1); the cap of 2 stays.

Related: docs/memory/workflow/decisions-made-product-296.md, docs/memory/commerce/supplier-feed.md

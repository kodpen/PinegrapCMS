---
name: erp-purchase-undone-cost
description: What the average cost becomes when a purchase invoice is cancelled or returned to the supplier whole; the last price stays a hint; a sale without a cost reads "Cost not known"
---

## What happens to the average cost when a purchase is returned whole or cancelled? (#20692)
- Architect (2026-12-25): a purchase returned whole takes its part out of the average with the last returned piece, as a cancelled purchase does; the last purchase price stays the hint for the next purchase and is never a cost.
- No other purchase stands and the average is that purchase's price: the `erp_product_costs` row is deleted, and every reader treats the product as one without a cost (`erp_stock_cost_was_the_purchase()`). Before, 1,800.00 stayed as the average and the stock value counted it.
- Another purchase stands: its price is what stays. "Stands" means not cancelled and not given back whole (`erp_stock_standing_purchases()`).
- A cancelled return brings the average back as it was.

## Which returns follow this?
- Those whose move changes no count: documents do not change stock, a product that tracks no stock, a part quantity. The purchase's own move decides, not the switch of today.
- Where the return takes the pieces off the count the average stays, as before; with other uncosted stock on hand that stock keeps the returned price. A cancellation deletes the row either way.

## How is the part taken out while the count is kept by hand?
- `erp_stock_average_without()`. The purchase's goods lie on top of the count, so they are added to it before they are taken out.
- A purchase move that changes no count keeps in `stock_after` the units it was averaged over; while no other purchase or return of one came after it these are used, so a sale or a hand-made count in between changes nothing. Older moves have 0 there and take the count of today.
- The result stays between the prices of the standing purchases, unless a typed (opening) cost shows: the average lies outside them, or the kept units give another figure.

## Can a return take a typed opening cost away?
- No: it comes back, to the rounding of the average (one unit at 5.00 under 100 bought at 9.00 comes back as 4.96); where nothing can be worked out the average stays.
- Limit: a typed cost under two purchases or more, with a later purchase or return, or a move from before the units were kept, can be read as the standing purchase's price: the row does not say that a cost was typed.

## Where does the last price come from once the row is gone?
- `erp_stock_price_hint()` reads the last purchase that was not cancelled; the line of a purchase invoice, a purchase order and the shares of a bought bundle use it. Profit and loss and the order's profit took it for an average of 0; they do not now.

## What does a sale without a cost show?
- Stock and cost and the invoice's Stock card: "Cost not known", before 0.00 (`erp_stock_move_cost_texts()`); a service or a donation keeps 0.00 (`erp-profit-service-without-cost.md`). The API keeps 0, and its description says what that means.

## What about a purchase returned before this?
- Nothing is rewritten. Cancel the return and enter it again; the cost goes.

Tests: `tests/erp_purchase_undone_test.php`. Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-stock-return-cost-rounding.md

---
name: erp-purchase-undone-cost
description: What the average cost becomes when a purchase invoice is cancelled or returned to the supplier whole; the last price stays a hint; a sale without a cost reads "Cost not known"
---

## What happens to the average cost when a purchase is returned whole or cancelled? (#20692)
- Architect (2026-12-25): a purchase returned whole takes its part out of the average with the last returned piece, as a cancelled purchase does; the last purchase price stays the hint for the next purchase and is never a cost.
- No other purchase stands and the average is that purchase's price: the `erp_product_costs` row is deleted, and every reader treats the product as one without a cost (`erp_stock_cost_was_the_purchase()`). Before, 1,800.00 stayed as the average and the stock value counted it.
- Another purchase stands: its price is what stays. "Stands" means not cancelled and not given back whole (`erp_stock_standing_purchases()`).
- A cancelled return brings the average back as it was.

## Does it matter whether documents change the stock?
- No: one rule for both ways of counting, for a return and a cancellation alike (`erp_stock_record()`). Architect (2026-12-25): once the purchase is returned whole its price is nobody's cost; other stock without a cost of its own reads "Cost not known", other stock with a cost keeps its own average.
- Symptom before: with documents changing stock, 10 pieces without a cost and 10 bought at 5.00 and returned kept 5.00 as the average; 10 pieces at 3.00, five of them sold before the return, came back as 2.00.
- The purchase's own move decides whether its goods are in the count, not the switch of today.

## Over which units is the part taken out?
- `erp_product_costs.costed_quantity`: the units the average was last worked out over. A return writes what it leaves of them, so returns in parts and a cancelled return follow each other. A sale, a stock count or a hand-made count in between changes nothing.
- They hold while no other purchase, or return of one, came after this one (`erp_stock_average_moved_since()`). Otherwise the count of today is taken, with the purchase's goods added where they never reached it.
- `erp_stock_average_without()` keeps the result between the prices of the standing purchases, unless a typed (opening) cost shows: the average lies outside them, or the kept units give another figure.
- A sale made in between keeps the cost it took.

## Can a return take a typed opening cost away?
- No: it comes back, to the millionth the average keeps (an average of before the fine columns: one unit at 5.00 under 100 bought at 9.00 comes back as 4.96); where nothing can be worked out the average stays.
- Limit: a typed cost under two purchases or more, with a later purchase or return, can be read as the standing purchase's price: the row does not say that a cost was typed.
- Limit: a typed cost equal to the purchase's price, or that the average rounds to, goes with the purchase and reads "Cost not known". It is typed again in Opening costs.
- Both limits are known and left (architect, 2026-12-25): mending them needs a mark on the cost row that says the cost was typed.

## Where does the last price come from once the row is gone?
- `erp_stock_price_hint()` reads the last purchase that was not cancelled; the line of a purchase invoice, a purchase order and the shares of a bought bundle use it. Profit and loss and the order's profit took it for an average of 0; they do not now.

## What does a sale without a cost show?
- Stock and cost and the invoice's Stock card: "Cost not known", before 0.00 (`erp_stock_move_cost_texts()`); a service or a donation keeps 0.00 (`erp-profit-service-without-cost.md`). The API keeps 0, and its description says what that means.

## What about a purchase returned before this?
- Nothing is rewritten. Cancel the return and enter it again; the cost goes.

Tests: `tests/erp_purchase_undone_test.php`. Parts of a unit: docs/memory/erp/erp-stock-part-taken-back-cost.md. Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-stock-return-cost-rounding.md

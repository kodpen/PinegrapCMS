---
name: erp-stock-overview
description: Start file for the ERP stock files (erp-stock-*): counts from documents and their cost, the stock count, the daily stock record and Stock Planning, and which file holds what
---

## What is ERP stock?
- Accounting › Stock and cost: the store's `products.inventory_quantity` moved by ERP documents, a shelf count, and a plan of what to buy. The count itself stays on `products`; the ERP keeps the moves, the cost and the plan beside it.

## Which rules bind it?
- Stock moves from documents are written in the document's transaction with `erp_stock_record()` and change counts after commit with `erp_stock_apply_pending()`; an order's invoice moves no count (`erp-stock-moves-and-cost.md`).
- A stock count is not a stock move: it carries no cost and writes `products` inside its own transaction (`erp-stock-count.md`).
- Owner (2026-12-05): applying a count keeps the sales and purchases made while it was open, through the stock each line kept at its scan (`erp-stock-count-scan-stock.md`).
- Stock Planning's decisions: `erp-stock-planning.md`; dead stock: `erp-stock-plan-dead-stock.md`.

## Which file holds what?
- Moves, the average cost and returns: `erp-stock-moves-and-cost.md`, `erp-stock-return-cost-rounding.md`, `erp-stock-undo.md`; what a return says about pieces already sold: `erp-stock-shortage-message.md`; what a line in square metres or kilograms says: `erp-stock-measure-notice.md`.
- A make, goods used and goods made from them: `erp-make-screens.md`, `erp-make-rules.md`, `erp-make-ledger.md`.
- Stock count (Stock counts screen, `POST /erp/stock-counts/...`): `erp-stock-count.md`, `erp-stock-count-scan-stock.md`.
- Daily stock record (`erp_stock_days`): `erp-stock-days.md`.
- Stock Planning: `erp-stock-planning.md` (start), `erp-stock-plan-forecast.md`, `erp-stock-plan-screen.md`, `erp-stock-plan-bell-api.md`, `erp-stock-plan-dead-stock.md`.

## How is a new part added?
- A new stock topic gets its own `erp-stock-<topic>.md` and a line here; a Stock Planning part goes under `erp-stock-plan-`.

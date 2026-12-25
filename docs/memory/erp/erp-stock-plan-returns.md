---
name: erp-stock-plan-returns
description: Why a customer's return is not taken off the units sold in Stock Planning: the speed is demand, and units put back are in the stock already
---

## Does a return lower the speed?
- No. Architect (2026-12-19, agent channel message 3805): a unit returned on a completed order stays counted as sold in `erp_stock_days.sold`, so in the speed and the season. Asked by the hunt of 2026-12-18 (#16508).

## Why not?
- The speed is the demand: what customers took from the shelf in a day. The quantity to order is already daily × days − stock − open orders (`erp-stock-plan-forecast.md`).
- A customer's return puts units back into the stock count only where staff say so (`commerce/order-returns-goods-into-stock.md`); those are in the stock the quantity subtracts, once. An order's ERP return invoice takes `stock_wanted = 0` from the sale's move (`erp-stock-moves-and-cost.md`).
- A unit staff put back by hand is in the stock the quantity subtracts, once. Taking it off the speed too would lower the order a second time.
- A return nobody said anything of has no mark that the unit sells again; a faulty or damaged one never returns to the shelf. Taking every return off would order too little there, and running out costs more than a few units too many.

## What is the known limit?
- A shop with many returns that are sold again is told to order somewhat more than it needs.
- Counting expected returns could read the put-back a received return records now. That is a feature for the owner to ask for, not a fault.

Related: docs/memory/erp/erp-stock-days.md, docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/commerce/order-returns.md

---
name: erp-stock-plan-hunt
description: Bug hunt of ERP Stock Planning (2026-12-18): the two faults fixed (back-ordered units, untracked products on the screen), what read clean, what was left
---

## What was fixed?
- To order left out units sold on back order: `erp_stock_plan_forecast()` cut a stock below 0 to 0, so a product at −5 was ordered 5 short. It now reads the stock as is for the quantity; days left stay 0. That branch was never reached (unsigned stock stops at 0) until #16543 handed the forecast the stock less the units owed (`erp-stock-plan-owed-units.md`).
- The screen listed a product switched off tracking stock (or made a bundle) since the night's rebuild, with its state, To order and a line in New purchase order. `erp_stock_plan_screen_sql()` now joins `p.inventory = '1'` (and `p.bundle = '0'`), as `GET /erp/stock-plan` and the bell already did (`erp-stock-plan-screen.md`).

## What read clean?
- Site days and time zone: order timestamps go through `date()`/`mktime()` in the site's zone; day arithmetic is on UTC noon, so month ends and clock changes keep whole days.
- Cancelled or uncompleted orders: only `complete`/`exported` orders and issued sales invoices not raised from an order count; the 14-day recount drops a sale cancelled since.
- Bundles: counted on their components from the sale's snapshot, else today's contents; a bundle is never planned.
- A product with no sales (Not enough history, To order 0), stock 0 (Runs out / Order now), the 36500-day cap, the 200-line split per supplier order, the settings ranges, the Recycle Bin filter, the API's filters and dead-stock fields.
- Numbers and dates on the screen go through `pg_format_number()` and `prepare_form_data_for_output(..., 'date')`.

## What was left?
- A returned item on a completed order still counts as sold (returns are not read). Architect (2026-12-19, agent channel message 3805): it stays so; the speed is the demand and a return puts nothing back into the stock count.
- A rebuild that resumes after midnight finishes with the new day's date; the rows built before midnight are one day old until the next night.
- The screen and the filled order form were not opened in a browser in this hunt.

Related: docs/memory/erp/erp-stock-planning.md, docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-plan-screen.md

---
name: erp-fine-unit-prices
description: Plan (owner 2026-12-25, polls 512 and 513): a unit price and a stock cost finer than a hundredth in the ERP, totals staying in hundredths; steps FP1-FP6
---

## What is built, and why?
- Every price was whole hundredths: 0.085 a word was read as 85.00 and 8,430 words became 716,550.00. #20461 refuses such a price and says to price by the 100 or the 1,000. A price per word, kWh, screw or printed page is daily work in every country.
- Owner (2026-12-25, poll 512): a unit price finer than a hundredth on ERP lines and account prices; the shop and the checkout do not change. Poll 513: the average and the last cost of stock kept fine too. Columns and rules: `workflow/decisions-made-schema-114.md`. Priority 6.

## Which rules does every step keep?
- A price is typed with at most four decimals (one constant); a fifth is refused with the sentence of #20461, never rounded. The reading is the one of `pg_amount_typed_figure()`.
- A fine column holds the whole price in millionths when it is finer than a hundredth, else 0; the old column always holds the price rounded to hundredths, half away from zero. One function gives a row's exact price; nobody reads the pair by hand.
- A line total is the exact price times the quantity, rounded once, through `erp_multiply_units()`; the editor's script does the same. Discount, tax, withholding, the document's totals and the ledger are worked from the line total, as before.
- A price is written with the currency's decimals, and with more only where it has them.
- Every copy of a line takes both columns: credit note, return, duplicate, quote to invoice, purchase order to invoice.

## Which steps? (claim as `[plan:erp-fine-unit-prices] FP1 — …`)
- **FP1** (M) `free` The schema step (five columns; its turn on the migration file is marked in the agent channel) and the model in `includes/erp/money.php`: the typed reading, the exact price of a row, the line total, the writing; all pure parts tested, the script twins too.
- **FP2** (M) after FP1: the editors of an invoice, a quote and a purchase document, their save, the printed document and every copy of a line. A quote, a purchase order and a template keep the price as a key of the line in `line_data`. Screen check.
- **FP3** (M) after FP1, beside FP2: an account's prices (screen, file, where a price fills a line) and the ERP's line files.
- **FP4** (M) after FP2: stock cost. A move's cost comes from the line total; the average and the last cost are kept fine and every reader asks one function: stock value, a count's value, order profit, a waybill's cost. A test: 10,000 pieces at 0.0085 are worth 85.00.
- **FP5** (M) after FP2: the API and MCP (`unit_price` stays integer hundredths, `unit_price_exact` is a decimal string; a write that sends both must agree), the webhooks and the assistant's proposals; e-documents out and in, and the accounting syncs. A service that cannot take the decimals is never sent a price that gives another total with the quantity: the line goes as one piece at its total, the description naming quantity and price.
- **FP6** (S) after all, by the architect: the lasting lines to `erp/`, this plan deleted.

## How is each screen put together?
- No new control. The "Unit price" box of a line and the price box of an account's price take the finer figure and show it as typed; the line total beside it stays in the currency's decimals.
- The printed document's price column widens by the figure alone; a document without a fine price prints as before.
- Under "Average cost" and "Last cost" nothing is added: the figure is written fine only where it is.

## What is not in it?
- A product's shop price, the cart, the checkout, marketplaces and feeds: whole hundredths.
- More than four typed decimals: the columns leave room, the constant is the owner's.
- An hourly rate and a "price per 100" field.

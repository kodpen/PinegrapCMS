---
name: erp-purchase-order-rate-source
description: How a purchase order edited on another date knows whether its exchange rate was recorded or typed, though its table stores no source; what is still read as typed, and the day its PDF names
---

## How is a recorded rate told from a typed one?
- `erp_purchase_orders` stores the rate without its source. `erp_invoice_form_rate_origin()` (`includes/erp/invoice_form.php`) works it out: a stored rate equal, at eight decimals, to one of the two newest recorded rates on or before the stored date (`erp_fx_rate_for()`) was recorded and follows a changed date; any other was typed and stays.
- A document that carries `exchange_rate_source` (invoice draft), even an empty one, is read by it and never compared.
- Before, every stored rate counted as typed: an order moved on Edit Purchase Order kept the old day's rate (#19005).

## Why two rates and not one?
- An order written before its day's rate is recorded takes the last earlier one. Once the day's own rate comes in, the rate recorded for the stored date is another figure, and the order would read as typed.

## What is read wrong?
- A typed rate that equals one of those two follows the date.
- Read as typed though recorded: an order dated several published days ahead, and one whose rate was corrected in the history afterwards. Only a stored source would be exact, a schema change.

## Which day does the PDF name?
- The day of the recorded rate that matched (Friday for an order dated on a Sunday); a rate read as typed keeps the order's date.

Related: docs/memory/erp/erp-fx-rate-on-a-document.md, docs/memory/erp/erp-purchase-orders.md

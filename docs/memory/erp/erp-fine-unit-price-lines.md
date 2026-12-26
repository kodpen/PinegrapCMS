---
name: erp-fine-unit-price-lines
description: A line of an invoice, quote or purchase document priced finer than a hundredth (0.085): how the editor, the save, line_data, the printed document and every copy of a line keep the price
---

## Which code carries the fine price of a line?
- A line in the code holds `unit_price` (hundredths) and `unit_price_fine` (millionths or 0), in a row of `erp_invoice_items` and in `line_data` alike; `erp_price_exact($line, 'unit_price')` reads it.

Related: docs/memory/erp/erp-fine-unit-price-model.md

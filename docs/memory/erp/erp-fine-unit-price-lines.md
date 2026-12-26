---
name: erp-fine-unit-price-lines
description: A document line priced finer than a hundredth (0.085) in the ERP: the editor, the save, line_data, the printed document, every copy of the line, what providers and the API get
---

## What does the "Unit price" box take?
- Up to four decimals: 0.085 a word for 8,430 words is 716.55. A fifth is refused by name, never rounded; the editor leaves such a line without a total.
- 1.085 is read by the site's decimal mark: 1.085 where a point is written, 1,085.00 where a comma is. Before, a line took it for 1,085.00 everywhere.
- When it is left the box is written out as it was read, and says so under 1.085: `erp-price-box.md`. It is filled the same way: 1.250,00 where a comma is written; before, always 1250.00.
- A currency without decimals takes a fraction in this box alone, as before (0.085 or 0.50 yen a piece: `commerce/typed-whole-amounts.md`); the line's amount is whole.
- Until the site's update has added the column, a third decimal is refused with the sentence of `erp-price-more-than-two-decimals.md`, 1.085 included.

## Which code carries the price of a line?
- A line holds `unit_price` (hundredths) and, only where the price is finer, `unit_price_fine` (millionths), in a row of `erp_invoice_items` and in JSON alike (`line_data` and `form_data` of quotes and purchase orders, templates, repeats). `erp_price_exact($line, 'unit_price')` reads it.
- A copy written field by field starts with `erp_price_fine_of($row, 'unit_price') +`; a write of a row adds `erp_invoice_line_fine_price_sql($line)` beside `unit_price`.
- A line without a fine price gets no new key: a quote's signature and the digest of an open draft are over what is stored, and saving an unchanged quote must not change it.
- `erp_manual_lines_build()` is the one place a typed line is totalled, `erp_return_build()` a returned one. A template in another currency empties both keys.

## What are services sent? (tried 2026-12-26, functions on a sandbox, no live service)
- `erp_line_at_its_price()`, for a service that multiplies: İşbaşı, Paraşüt and the ERP Export sheet get 8,430 x 0.09 with 42.15 off, so 716.55. The buyer's e-document then shows 0.09 and a discount nobody gave.
- Xero and QuickBooks get one piece at 716.55, "8430 × Translation" in the description.
- A line that comes to 0.00 whose rounded price would come to 0.01 goes at a price of 0.

## What does the API say?
- `unit_price` is the rounded one (9) beside the right `line_total`; the webhooks, the assistant's proposal card and the ERP's invoice CSV write it too. A change that leaves `lines` out keeps the fine price. One that sends back the lines it read, with 9, is stored at 0.09 and the document grows from 859.86 to 910.44: FP5 of the plan.

Tests: `tests/erp_fine_price_lines_test.php`.

Related: docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/erp/erp-draft-invoice-stale-save.md, docs/memory/erp/prices-with-tax-books.md

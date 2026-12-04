---
name: erp-fx-rate-on-a-document
description: Which exchange rate a saved foreign-currency form takes (empty box, typed, a recorded rate shown again on edit), how its source is shown, and the rate bounds of an expense
---

## Which rate does a saved form take?
- `erp_fx_rate_pick($typed, $recorded, $date, $kept)` (`includes/erp/fx.php`): an empty box takes `erp_fx_rate_for()` of the date (that day or the last earlier one); a typed figure is `manual` on the document's date, unless it equals the recorded rate (within 0.0000005), which keeps the feed's source and day.
- `$kept` is the stored document's `rate` and `source` when it is edited in the same currency. A figure that is still that stored recorded rate is the box showing what is stored, so it follows the new date. A rate entered by hand stays.
- Recorded sources are the feeds; `manual`, `api`, `document`, `order` and `base` are not (`erp_fx_rate_source_recorded()`).
- Used on Edit Expense (`add_erp_expense.php`). Until #13185 an expense moved to another date kept the old day's rate, stored as `manual`. The invoice, quote and purchase order editor (`invoice_form.php`, `erp_invoice_editor.js`) still does: issue #13187.
- The API keeps its own rule: a stored rate stays unless the currency, rate or issue date is sent (`erp_api_document_header()` in `api_documents.php`).

## How is the source shown?
- `erp_fx_rate_source_label()`: Entered by hand, Sent through the API, From the e-document, Rate of the order, Frankfurter (ECB), HexaRate; nothing for the home currency. View invoice printed the raw code (`manual`) until #13185.

## Which bounds does an expense keep?
- `erp_expense_save_check()` refuses a rate past `ERP_MAX_EXCHANGE_RATE` (`erp_exchange_rate_refusal()`) and a total past the integer range in the home currency (`erp_base_amount_fits()`), as invoices do (erp-money-overflow). Add Receipt does not yet: issue #13188.
- Rate columns keep six decimals, too few for a weak currency against a strong home currency: issue #13189 (a schema question).

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/commerce/exchange-rates-update.md

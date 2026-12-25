---
name: erp-fx-rate-on-a-document
description: Which exchange rate a saved foreign-currency form takes (empty box, typed, a recorded rate shown again on edit), how its source is shown, and the rate bounds of an expense
---

## Which rate does a saved form take?
- `erp_fx_rate_pick($typed, $recorded, $date, $kept)` (`includes/erp/fx.php`): an empty box takes `erp_fx_rate_for()` of the date (that day or the last earlier one); a typed figure is `manual` on the document's date, unless it equals the recorded rate (`erp_rate_same()`), which keeps the feed's source and day.
- `$kept` is the stored document's `rate` and `source` when it is edited in the same currency. A figure that is still that stored recorded rate is the box showing what is stored, so it follows the new date. A rate entered by hand stays.
- Recorded sources are the feeds and `store` (a rate typed in Currencies); `manual`, `api`, `document`, `order` and `base` are not (`erp_fx_rate_source_recorded()`).
- Used on Edit Expense (`add_erp_expense.php`, #13185) and on the draft invoice, quote and purchase order editors (#13187): `erp_invoice_form_read($liveform, $user, $stored)` picks through `erp_invoice_form_rate()`, `$kept` from `erp_invoice_form_rate_kept()` (stored rate and source while the form keeps the stored currency). Before, a document moved to another date kept the old day's rate, stored as `manual`, and View invoice said "Entered by hand".
- The editor screens pass the stored row as the cards' `stored` option; `erp_invoice_form_rate_auto()` then marks the rate box `data-erp-rate-auto="1"` when it shows the stored recorded rate, so `refreshRate()` in `erp_invoice_editor.js` refetches it on a date change. A typed figure loses the mark on input and stays. New documents pass no stored row. Issued invoices are not edited here (`edit_erp_invoice.php`).
- A quote has no source column: `erp_quote()` reads the source and the day from `form_data` (`erp_quote_rate_origin()`, #18999). A purchase order keeps neither, so its rate still stays on a changed date (issue #19005).
- The API keeps its own rule: a stored rate stays unless the currency, rate or issue date is sent (`erp_api_document_header()` in `api_documents.php`).

## How is the source shown?
- `erp_fx_rate_source_label()`: Entered by hand, Sent through the API, From the e-document, Rate of the order, Set in Currencies, Frankfurter (ECB), HexaRate; nothing for the home currency. View invoice printed the raw code (`manual`) until #13185.

## Which bounds does an expense keep?
- `erp_expense_save_check()` refuses a rate past `ERP_MAX_EXCHANGE_RATE` (`erp_exchange_rate_refusal()`) and a total past the integer range in the home currency (`erp_base_amount_fits()`), as invoices do (erp-money-overflow). Add Receipt does not yet: issue #13188.

## How many decimals does a document's rate keep?
- Eight (`ERP_RATE_DECIMALS`, `includes/erp/money.php`), as `currency_rates.rate` and `orders.charged_rate` do. The `exchange_rate` column of `erp_invoices`, `erp_quotes`, `erp_purchase_orders`, `erp_expenses`, `erp_account_transactions` and `erp_cash_transactions` is `DECIMAL(18,8)` since step 11.0.316 (`upgrade_2026_11_0_erp_rate_decimals()`, PR #13531, owner decision schema-64).
- Every save writes `erp_rate_text()` (8 decimals, never a float cast's `6.13E-5`); `erp_fx_rate_out()` prints up to 8 and at least 4; `erp_rate_same()` calls two rates equal within half the eighth decimal; the CSV/XLSX exports print 8.
- Why: at six, IDR in USD (0.00006130) was stored as 0.000061, so 100,000,000 IDR read 6,100.00 USD instead of 6,130.00 (#13189). Rows saved before the step keep their six decimals; nothing is rewritten.

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/commerce/exchange-rates-update.md

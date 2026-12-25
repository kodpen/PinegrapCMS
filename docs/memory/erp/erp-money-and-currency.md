---
name: erp-money-and-currency
description: ERP money storage (integer minor units), the single rounding point in money.php, tax-inclusive splits, home-currency rule, *_base columns, opt-in FX switch, rate history and the fx_diff ledger line.
---

## How is money stored and rounded in the ERP?
- Integer minor units (kuruş), `BIGINT`, as elsewhere; no `bcmath`. Rates `DECIMAL(6,3)` / `DECIMAL(18,8)`, quantities `DECIMAL(15,4)`, priced at those four places (erp-line-quantity-places).
- `includes/erp/money.php` is the single multiply/round point, `pg_tax_apply_rate()` the checkout's tested copy; open no other. `erp_apply_rate()` is the only amount × rate, `erp_line_total()` the only amount × quantity, `erp_allocate()` splits one amount over lines (largest remainders, parts add up). Rounding is half away from zero on the exact product of the written decimals (`erp_multiply_units()`, erp-line-total-and-rate-rounding), never an `(int)` cut.
- A tax-inclusive amount is split with `erp_split_gross($gross, $rate)` (net + tax = gross exactly, rate × net within a kuruş); never `/ (1 + rate)`. A document's taxes are taken per rate group (`erp_rate_vat()`, erp-vat-per-rate-group), and a rate's gross total is split with `erp_rate_amount()` (#1211): erp-discounted-order-vat, erp-order-charges-vat.

## What is the home currency?
- The store's main currency, not `'TRY'`: the ERP follows `BASE_CURRENCY_CODE` (`erp_base_currency()`, `includes/erp/fx.php`). Pinegrap installs worldwide; no country-specific rate source or tax rule enters the core.
- Converted columns are `*_base` (`amount_base`, `grand_total_base`; renamed from `*_try` before 2026.4.4 shipped, migration 4.49).
- Convert a booked value with `erp_home_value()` (`erp-home-figures-whole-units.md`); rate = home currency per 1 unit of document currency. Whether to: `erp_document_in_base()`, not the code (`commerce/base-currency-move-erp.md`).
- Display with `erp_money_out_currency($kurus, $code)` (symbol from `currencies`, read only for another currency); the visitor currency rate is NOT applied. `erp_money_out()` is its home-currency wrapper. Separators and other formats: erp-number-input-and-display.

## How is foreign currency switched on?
- Opt-in: `config.erp_fx_enabled` / `ERP_FX_ENABLED`. Off: forms ask for no currency and use the home one; money on a foreign invoice stays in the invoice's (erp-receipt-foreign-invoice-switch-off).
- On: allowed codes = `ERP_FX_CURRENCIES` ∩ `currencies` − home (`erp_fx_currencies()`).
- Rate history: `currency_rates (rate_date, base_code, currency_code) UNIQUE`, written by `update_exchange_rates.php` (fetch in `includes/fn/currency_rates.php`: Frankfurter then HexaRate, TLS verification on). `pg_currency_rate($code, $date)` returns that day or the last earlier day.
- An order's invoice: its charged currency at its rate (erp-order-invoice-currency); any other foreign invoice is entered by hand (erp-manual-invoice-draft-issue).

## How is the exchange difference posted?
- For an invoice by `erp_fx_post_difference()` (an account at zero: `erp-fx-square-account.md`), inside the transaction that makes a foreign invoice `paid`: a receipt (`erp_post_receipt()`, `cash.php`), a later allocation (`erp_settlement_allocate()`, `settlement.php`) or a return (`erp_invoice_return()`). Only while `erp_fx_auto_diff()` (`config.erp_fx_auto_diff`, default 1; FX on or off).
- One `kind='fx_diff'` row (`doc_type='fx_diff'`, `doc_id` = invoice as idempotency key). Amount: `erp_fx_difference()`, base collected − base of invoice less returns, no excess.
- A return closes the invoice when what was collected now covers the rest (1,000 EUR invoiced at 30, 600 collected at 35, 400 returned: 21,000 − 18,000 = 3,000 difference). Until #1071 the return path posted nothing.
- `erp_settlement_after_reopen()` reverses it when the invoice leaves `paid` and works it out again when it stays paid with an allocation less (#18843). Details: erp-receipt-corrections-and-gift-card.

Related: docs/memory/erp/erp-manual-invoice-draft-issue.md, docs/memory/erp/erp-number-input-and-display.md

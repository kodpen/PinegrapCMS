---
name: currency-rate-eight-decimals
description: currencies.exchange_rate is DECIMAL(18,8) from 2026.11.0 (#16195): eight-decimal rounders, the largest rate 9,999,999,999, how the list shows a rate; stored rates are not rewritten
module: store_currencies
---

## How many decimals does a store currency's rate keep?
- Eight, the scale of `currency_rates.rate`, `orders.charged_rate` and the ERP document rates (`workflow/decisions-made-schema-64.md`). Owner (2026-12-18): "8 ondalığa genişlet", for #16195.
- Step 11.0.333 (`upgrade_2026_11_0_currency_rate_decimals()`, `includes/migrations/2026.11.0.php`) changes the column from `DECIMAL(10,5)` to `DECIMAL(18,8) NOT NULL DEFAULT 0`; a column already `decimal(18,8)` is skipped, so a rerun changes nothing. A new install reaches it through the same step; the released CREATE TABLE text is not changed.
- Stored rates are not rewritten: a rate gains the precision when it is next saved, refreshed or rebased.

## What was the symptom?
- On a store whose base is a weak currency (VND, IDR, IRR, UZS) a strong currency's rate lost most of its figures: EUR on a VND store (0.0000363) was kept as 0.00004, every EUR price about 10 % too high; a rate under 0.000005 could not be kept at all (Update Exchange Rates reported it failed, Edit Currency refused it). The market cart's rate and `charged_rate` (`1 / currencies.exchange_rate`) took the rounded figure.

## Where is the scale written?
- `includes/fn/store_currencies.php`: `PG_STORE_CURRENCY_RATE_DECIMALS` (8), `PG_STORE_CURRENCY_RATE_MAX`, `pg_store_currency_rate_text()` (pure: eight decimals, a dot, never `6.0E-5`). The rounders `pg_store_currency_rate_storable()`, `pg_currency_form_exchange_rate()` and `api_store_currency_rate_stored()` all go through it, as do the moved-rate checks of the refresh, the rebase and `api_store_currency_kept()`.

## What is the largest rate?
- 9,999,999,999 (`PG_STORE_CURRENCY_RATE_MAX`; `PG_CURRENCY_FORM_MAX_RATE` and the API schema's `max` follow it). The column holds ten whole digits, but its top 9999999999.99999999 is not a float: it reads as 1e10 and would overflow, so the limit is the largest whole figure. Before, 99999.99999.

## How is a rate shown?
- The currency list and the dashboard card (widget 16): `pg_store_currency_rate_shown_decimals()` (pure), five decimals as before, up to eight when the figures past the fifth are not zeros ("0,92000", "0,0000363"). The add/edit box and the quick edit fill all eight (`ui/currency-exchange-rate-box.md`).

## Tested?
- `tests/store_currency_rates_refresh_test.php`, `tests/store_currency_market_rebase_test.php`, `tests/currency_form_test.php`, `tests/api_store_currencies_test.php`, `tests/currency_list_edit_test.php`.

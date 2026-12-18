---
name: currency-exchange-rate-box
description: Exchange rate box on add/edit currency: eight decimals like currencies.exchange_rate DECIMAL(18,8) and the rate updater (#1341, #16195); Update Exchange Rates announces only the rates it wrote
---

## How many decimals does the exchange rate box take?
- Eight (`PG_STORE_CURRENCY_RATE_DECIMALS`). `currencies.exchange_rate` is `DECIMAL(18,8)` and every write goes through `pg_store_currency_rate_text()`, so the panel box matches the column and the updater (`commerce/currency-rate-eight-decimals.md`).
- `includes/forms/currency_form.php` draws it with `pg_money_mask_attributes(null, PG_STORE_CURRENCY_RATE_DECIMALS)` (the money mask with eight decimals always shown, `money-field-input-mask.md`), `maxlength` 22 (`9.999.999.999,99999999`, the largest rate with grouping) and `inputmode="decimal"`, so a phone keyboard offers the decimal separator a rate below one needs.
- Every other money box keeps the default two decimals: `$decimals` defaults to 2 in `pg_money_mask_attributes()`, `pg_money_mask_html()` and `pg_format_input_amount()`.

## How is it filled and stored?
- Filled with `pg_format_input_amount($row['exchange_rate'], PG_STORE_CURRENCY_RATE_DECIMALS)`: the panel's decimal separator, no grouping (`0,02853000` in Turkish).
- Read with `pg_normalize_amount()`; a numeric result is stored through `pg_store_currency_rate_text()`, so a small rate is written `0.00006000`, not the float cast `6.0E-5`. A base currency is still forced to 1.
- The mask always posts all eight decimals, so the three-digits-after-a-single-separator rule of `pg_parse_amount()` never decides a posted rate.
- The list's quick edit has no mask: `pg_parse_amount()` reads one mark with no digit, a leading 0 or four digits or more before it as a decimal, so `0,025` on a panel writing `0.025` is not stored as 25 (#15136, #15144; `parse-amount-thousands-group.md`).

## What was the symptom?
- #1335 (PR #1341): the box had the two-decimal money mask and was filled with two decimals, so a rate the updater stored as 0.02853 opened as 0,03 and any save of the currency (even of its name) wrote 0.03 back. Rates already saved that way stay rounded until the updater or an admin rewrites them.
- #16195: with five decimals EUR on a VND store (0.0000363) was kept as 0.00004; the box and column now keep eight.

## What was checked?
- `tests/money_mask_test.php`: the decimals passed reach the mask attributes and tag form, two stay the default, and `0,02853`, `16.000,00000`, `16,000.12345` read back. `tests/currency_form_test.php`: the box's eight decimals and maxlength.
- Live installs that have not run the 2026.11.0 step still have five decimals; MySQL rounds a longer rate to that scale silently, as before.

## What does Update Exchange Rates report?
- `update_exchange_rates.php` counts the currencies it wrote and adds the notice `{var:1} exchange rates were updated` only when that count is above 0; each currency with no feed answer keeps its own `Failed to update exchange rate for currency …` mark.
- When currencies were wanted and neither feed answered, one error says the rate services could not be reached and the rates were not changed. Before, `The exchange rates have been updated.` was always added, so a run with both feeds down showed the red failures beside a green success. Pinned by `tests/exchange_rates_indexnow_result_test.php`.

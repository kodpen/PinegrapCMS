---
name: bug-hunt-areas-store-currencies
description: The store currencies bug hunt (2026-12-02, PR #12920): six faults fixed (rate refresh, visitor's pick, names, price sign, two screen faults), what read clean, what was left
module: store_currencies
---

## Which area was hunted?
- All Currencies (`view_currencies.php`, `includes/fn/currency_list_edit.php`), Add/Edit Currency (`add_currency.php`, `edit_currency.php`, `includes/forms/currency_form.php`), Update Exchange Rates (`update_exchange_rates.php`), `includes/fn/store_currencies.php`, `includes/fn/currency_rates.php`.
- The API's currency writes (`includes/api/resources/store_currencies.php`) and the visitor's choice: `update_currency.php`, the pickers, `init.php`'s `VISITOR_CURRENCY_*`, `prepare_price_for_output()`.

## What did the hunt fix? (PR #12920)
- The rate refresh wrote a fetched rate the column cannot keep: 0.00000 (the currency left the pickers, prices read 0.00) or cut to 99999.99999. Now `pg_store_currency_rate_storable()`; such a code is failed (`api/api-store-currency-writes.md`).
- `update_currency.php` kept any posted id and wrote its code on the cart's order, also with markets on or a 0 rate. Now `pg_visitor_currency_choice()` (`commerce/visitor-currency-zero-rate.md`).
- The site's pickers in custom layouts and widgets, the converted-total note and two panel filters printed the stored English name (`commerce/currency-names-display.md`).
- `prepare_price_for_output()` printed "-$0.00 USD" for a negative base cent shown at a small rate: the sign now follows the amount rounded to cents (`tests/visitor_price_negative_zero_test.php`).
- Seen on the sandbox: All Currencies' reverse rate read "1 XAU = 0,0000 TRY" for a large rate (`commerce/currency-names-display.md`); the Edit Currency Summary showed `&euro;` (`core/currency-symbol-as-text.md`).

## What read clean?
- The form checks (code, base switch, rate bounds, delete of the base), the shared save with `$kept`, the API's checks and kept columns, the list quick edit, `init.php`'s visitor and market currency, `pg_visitor_amount()` / `pg_visitor_price()`.
- On a sandbox at 1440 and 390 px, light and dark: All Currencies with a 100-character name, Add Currency, Edit Currency of the base and of another currency; a catalog page's picker, a pick of EUR and a forged post of a 0-rate id. No PHP notice or script error.

## What was left?
- Nothing of the two left faults: deleting a currency, or changing its code, that a market is priced in is refused, and a new base rebases the rates in the same save (`commerce/currency-form-rules.md`), both by the architect's call of 2026-12-02.

---
name: currencies-countries-hunt
description: Third bug hunt of the store's Currencies and Countries screens and their site use (2026-12-18): nothing fixed; what read clean and what was seen and left
module: store_currencies, store_regions
---

## Which area was hunted?
- All Currencies, Create / Edit Currency, All Countries, Create / Edit Country, their quick edits (`currency_list_edit.php`, `country_list_edit.php`), the write paths (`store_currencies.php`, `store_regions.php`), the form rules (`includes/forms/currency_form.php`, `country_form.php`), and the site's use: `init.php`'s visitor currency, `update_currency.php`, the pickers, `prepare_price_for_output()`, the checkout country lists and default country.
- Earlier hunts of the same area: `currencies-hunt.md` (#15136, 2026-12-18) and `countries-hunt.md` (#16256). This one read what they had not listed.

## What was fixed?
- Nothing: no fault a user meets was found.

## What read clean?
- Rights: every screen calls `validate_ecommerce_access()`; both quick edits check the same rights (role under 3 or `manage_ecommerce`). Every post checks the CSRF token; Update Exchange Rates checks the token its link carries.
- Rates: the box is read with `pg_normalize_amount()`, a rate that rounds to 0.00000000 at eight decimals is refused, so is one above 9,999,999,999. A new base rebases every rate (X per new base = old X rate / new base's old rate; the old base gets 1 / that rate), rounded, never cut.
- Base: it can neither be deleted nor switched off, on the screen, the quick edit or the API; `init.php` falls back to USD only with no base row.
- Codes: a currency code is three Latin capitals and is refused when taken (the `utf8mb4_unicode_ci` column compares without case); a country code is refused when another country has it.
- Delete: a currency that a market is priced in is refused. A country delete clears every table that holds its id (`states`, both zone xrefs, `market_countries`, the states' verified addresses). Orders, ship-tos and address books keep the code.
- Readers of a missing or 0 rate: the supplier feeds (`pg_supplier_feed_context()`, `pg_supplier_feed_rate_of()`) take rate 0 and write no price. `pg_order_today_rate()` falls back to the rate history, and the pickers leave a 0 rate out (`exchange_rate != '0'` compares as a number).
- Text: every user message on the four screens goes through `lang()` (the bare `output_error('Query failed.')` lines aside, as across the panel); names and codes are printed through `h()`.

## What was seen and left?
- In a currency without decimals (JPY, KRW) chosen with the classic picker (no markets), `prepare_price_for_output()` prints two decimals (`¥1,234.57 JPY`). The order is charged in the base currency, so only the printed figure is affected. A market cart rounds to whole units (`market-currency-whole-units.md`). Left as display.
- The All Currencies quick edit that makes a currency the base does not show Edit Currency's warning about a rate the new base could not rebase (`pg_store_currency_rebase_unwritten()`). That rate keeps its old value until the next Update Exchange Rates. Only a rate past the column's limits reaches it.
- `pg_money_format_json()` and `pg_plain_text_currency_symbol()` decode a symbol only when it starts with `&`. A mixed symbol like `R&#36;` reaches the storefront script and plain-text mail undecoded. The money reader removes non-digits anyway, and no shipped currency stores such a symbol.
- A currency symbol is stored and printed as HTML (`&#8378;`), unescaped. The 10-character column keeps a script out, but a tag like `<b>` fits.

Related: docs/memory/commerce/currencies-hunt.md, docs/memory/commerce/countries-hunt.md, docs/memory/commerce/currency-form-rules.md

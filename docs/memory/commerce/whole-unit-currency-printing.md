---
name: whole-unit-currency-printing
description: An amount in a currency without a smaller unit (JPY, KRW, CLP, VND, XOF) prints ¥3,300, not ¥3,300.00, on the site, panel, ERP and mails; a stored fraction is still shown
module: order_currency, ecommerce
---

## How many decimals does an amount print with?
- `pg_money_decimals($amount, $code)` (`includes/fn/order_currency.php`, pure) answers: none for a whole amount in a currency without decimals (`pg_currency_decimals()`, the only list of them), two for anything else. `pg_money_figure()` writes the figure with it.
- An amount stored with a fraction in such a currency (an older order, a price typed as 19.99) prints it in the panel: ¥19.99. It is never hidden behind a rounded one.
- The shop's own pages print what is charged: that price is charged as ¥20 (`pg_market_own_minor()`), so the customer reads ¥20.
- An average is worked out, not stored, so the dashboard's Orders box rounds it to whole units.
- The seven currencies counted in thousandths print three decimals, the third always 0 (`three-decimal-currencies.md`). Euros, dollars and lira print what they printed before PR #19980.

## How does a money function know the currency?
- `pg_format_money()` and `pg_money_text()` take the code as their fourth parameter. Without it `pg_money_code_of()` infers it: the code after the figure, then the base currency's symbol, then the visitor's.
- "¥" is JPY and CNY, "$" is CLP and USD: pass the code wherever an order, an invoice or a market may be in another currency than the base.
- An amount converted by the classic currency picker into a whole-unit currency is rounded: "¥1,235 JPY", not "¥1,234.57 JPY".

## How do the browser scripts know it?
- The server hands them the number of decimals; no script has a list of currencies and none reads it from the symbol.
- Storefront: `software_money_format` (`pg_money_format_json()`), read by the code after the figure; no code is the base currency. `frontend.min.js` is patched by hand with `frontend.src.js`.
- ERP invoice editor and expense form: `data-currency-steps` (100 is a currency without decimals), from `erp_invoice_form_currency_steps()`. Counter sale, offer editor, product builder, order charts and the refund dialog: one `decimals` value each.
- `erp/money.php` loads `order_currency.php` itself, so a script that takes only the ERP's money functions works.

## Which places keep two decimals?
- What a machine reads: product feeds, structured data, marketplace and carrier requests, CSV and Excel exports, the API. "3300.00" is a valid number there and importers rely on the form.
- Boxes a price is typed in show a whole amount without decimals and refuse a new fraction: `typed-whole-amounts.md`.
- `tests/whole_unit_currency_printing_test.php` refuses a second list of currencies; the lists of payment providers, marketplaces, the installer's countries and the API's ISO minor units are named there with their reasons.

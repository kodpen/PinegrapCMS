---
name: currency-symbol-as-text
description: A stored currency symbol is HTML (&#8378;): raw into HTML, decoded (pg_money_text(), html_entity_decode()) before h(), .text(), a canvas or a script; fixed spots, the guard test
---

## What does the currencies table hold?
- `currencies.symbol` is HTML for the pages that print it: the starter data has `&#8378;` (TRY), `&euro;`, `&pound;`, `&yen;`, `$`; an API write stores the text escaped (`api_store_currency_symbol_stored()`). `init.php` defines `BASE_CURRENCY_SYMBOL` and `VISITOR_CURRENCY_SYMBOL` from it as stored.
- The stored value stays as it is: site output prints it raw.

## How is it printed?
- Into HTML as markup: raw, as `pg_format_money()` and `prepare_amount()` return it (their result is HTML).
- Into text that is escaped or drawn later (`h()`, jQuery `.text()`, `textContent`, a Chart.js canvas, a plain-text mail, a PDF, a log line): decoded first. Money: `pg_money_text($amount, $symbol)`, or `pg_visitor_money_text($base_amount, $symbol)` for a base amount shown converted (a widget token); the symbol alone: `html_entity_decode($symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8')`. `h()` after that still shows a symbol typed as markup as text.
- Never `h(pg_format_money(…))`, `h(prepare_amount(…))` or `h(BASE_CURRENCY_SYMBOL)`: the entity is escaped twice and the screen reads `&#8378;0,00`.
- A decoded symbol printed into a `<script>` goes through `json_encode(…, JSON_HEX_TAG | JSON_HEX_AMP)`, so no `<` in it can end the element.
- `pg_money_text()` decodes only a symbol that starts with `&`.

## Where was it fixed?
- #8391, all showed `&#8378;`: Edit User › Store Credit, the balance and the cards' amount and balance (`pg_credit_staff_money()`, `includes/fn/store_credit_staff.php`); the container form's Summary cost (`data-symbol`, written with `.text()`, `includes/forms/container_form.php`); the orders list's total sparkline tooltip (`$orders_chart_data['currency']`, `view_orders.php`).
- #8393, the site widgets: the order form's `__currency_symbol`, the catalog's escaped price tokens, the cart and express order list rows (`pg_visitor_money_text()`, [[widget-currency-symbol-once]]).
- Earlier: the API (`api_currency_symbol_text()`, #1010, `api/api-currency-symbol.md`), the new dashboard cards (`pg_dashboard_v2_money()`, #6359, `ui/dashboard-v2-shop-cards.md`), Site Log lines (`pg_order_log_money()`, `commerce/site-log-money-sign.md`), the Workspace (`ws_money_out()`).
- #12920: the Add/Edit Currency Summary's Symbol row showed `&euro;`; drawn through `pg_currency_form_symbol_text()` and decoded by the screen's script (`DOMParser`) as the box is typed in (`includes/forms/currency_form.php`).

- #20899, both showed `&#8378;50,00` (euro, pound and yen alike): "Get access:" of a sold private page, on the sign-in page, the refusal and the account page (`pg_order_access_sales_html()`: the price is decoded, then escaped with the product's name), and Modify Selected's Price Change Method samples (`pg_product_mass_price_method_options()` takes `pg_money_text()`).

## Is a price made as `plain_text` plain text?
- No: `prepare_price_for_output(…, 'plain_text')` and `pg_product_price_output()` leave out the styling only. The symbol is still the stored entity, so decode it before `h()`, or pass `$show_html_entity_symbol = false`.

## What holds it?
- `tests/panel_currency_symbol_text_test.php` reads every product file (`data/` and `includes/local/` left out) for `h()` around `pg_format_money(`, `pg_visitor_money(`, `prepare_price_for_output(`, `prepare_amount(` or a stored symbol constant (also behind `defined('…') ?`), and pins the container Summary and the orders chart.
- `tests/store_credit_staff_test.php`: the card's money (`&#8378;`, `&euro;`, `$`, a symbol typed as markup).
- `tests/price_symbol_escaped_once_test.php`: the two spots of #20899 with lira, euro, yen and `$`.

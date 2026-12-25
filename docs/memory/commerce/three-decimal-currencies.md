---
name: three-decimal-currencies
description: The seven currencies counted in thousandths (BHD, IQD, JOD, KWD, LYD, OMR, TND) keep amounts to two decimals, print three (1.250) and refuse a typed third decimal other than 0
module: order_currency
---

## How is 1.255 kept in a shop in Kuwait?
- It is not kept: every amount is stored in hundredths, for every currency, and no other unit was added. "1.250" is taken, "1.255" is refused with a sentence that names the limit ("enter 1.25, not 1.255"). It is never rounded.
- Architect (2026-12-24): the limit stays, is told where a currency is chosen, and never bites silently (PR #20266).

## Which function answers what?
- `pg_currency_thousandths_codes()` is the only list; the setup's country table is held equal to it by a test.
- `pg_currency_decimals()` is the storage answer (2 for the seven). `pg_currency_written_decimals()` and `pg_money_decimals()` say what is written (3).
- `pg_money_fraction_refusal($label, $minor, $code, $stored, $typed)` refuses. `$minor` is already rounded, so a door passes **what was typed** as the last argument; without it the seven are not checked.
- `pg_money_thousandth_refusal()` is the same for a text alone, `pg_money_cell_refusal()` for a file's cell (a point is the decimal mark there), `pg_money_fraction_sentence()` for a screen that keeps only an error code.

## Is "1.250" in a box 1¼ or 1250?
- 1¼ where the site language writes a decimal point, 1250 where it writes a comma, and the other way round for "1,250" (`pg_amount_typed_figure()`, used by `pg_parse_amount()` and `erp_kurus()`). A box is filled with the site's mark, so it reads back what it shows. The refusal repeats the figure as it was read.
- ERP readers take the currency of the document: `erp_kurus($value, $currency)`; without one the base currency counts.

## The scripts?
- `software_format_money()` (frontend.src.js and the hand-kept frontend.min.js) prints three. The offer editor sends a third decimal to the server as part of a cent and `_pg_offer_thousandth_errors()` refuses it. The counter sale, the ERP invoice and the expense screen read through `pg_typed_amount.js`; the counter sale shows a message at once.
- The Workspace record card (`typedNumber()` in workspace.js) and `/price` (`ws_command_parse_amount()`) group three digits in every other currency; for the seven they follow the site's mark. The card's field says so itself (`thousandths` of `ws_quick_edit_field_meta()`), an account's credit limit by the account's currency.

## The API, payments, structured data and e-invoices?
- The API's money stays integer hundredths; `GET /meta` says that 1255 is 12.550 dinars. Stripe is sent thousandths (`pg_payment_stripe_amount()`); PayPal, PayTR and iyzico take none of the seven. Structured data, feeds and e-invoice XML keep two decimals, which are valid there.

## Where is the limit told?
- On the currency screen under the code, and in the setup's summary when the country's currency is one of the seven (`pg_currency_thousandths_note()`).

## What does not refuse a third decimal yet?
- The product import and the market price import (they round), the refund boxes of an order and a return, Edit Products (bulk), minimum orders, form payments, credit points and the amounts in a Workspace flow's steps (they round; a return's box refuses "1.250" too): issue #20308. The counter sale's empty amount boxes still show 0.00 as their hint (`includes/local_sale.php`).

## Tests?
- `tests/three_decimal_currencies_test.php`: a shop in Kuwait and one in Tunisia (French, decimal comma), and a lira shop that is told nothing.

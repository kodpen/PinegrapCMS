---
name: three-decimal-typed-doors
description: Where 1.255 typed in dinars is refused by name beside the panel forms (product file, refunds, bulk prices, form fee, flows, supplier feed), and how a feed's 1.250 is read
module: order_currency, returns, minimum_order, market_prices, form_payments, store_credit_points, supplier_feed
---

## Which question does every door ask?
- `pg_money_fraction_refusal()` with the text as it was typed; a cell of a file asks `pg_money_cell_refusal()`. "1.250" is one and a quarter. A currency with two decimals or none keeps what it had. The rules are in [[three-decimal-currencies]]. Before #20368 these places rounded 1.255 to 1.26 without a word (issue #20308).

## What does a product file do with a price cell of 1.255?
- The row stays out; the report names its row, its product and each such column, "price:Gulf" of a market in the market's currency (`fractions` of `pg_products_import_row_prices()`, `pg_market_price_import_refusals()`). The other rows go in.
- A workbook's 0.30000000000000004 or 1.25E+1 is taken to eight decimals first, so it is no third decimal.
- A CSV written with a decimal comma: "1,250" is one and a quarter for these currencies, "1.234" stays a thousand (`pg_products_import_comma_cell()`).

## The refunds?
- View Order hands the text over as `typed` to `pg_order_refund_plan()`; the API sends hundredths and has none. View Return reads "1.250" by the order's currency (`pg_return_amount_cents($value, $currency)`); any other currency still refuses three decimals there.

## A form's fee?
- `pg_form_fee()` answers the error `fraction`; `pg_form_payment_amount_message()` has the sentence for the visitor's form, a saved form finished later and one staff type in.

## Workspace flows and scheduled actions?
- A money box of the canvas (`dinarInput()` in workspace_flow.js) is a text box: 125 hundredths for 1.250; a refused figure is kept as typed, marked, and named among the flow's problems, so it is not published (`ws_flow_condition_money_problems()`, `ws_step_change_money_problems()`).
- A scheduled action's sum is refused on save. A flow published before with 1.255 runs on with the amount it compared with before.
- Money columns of workflow tables keep the decimals their column says and are not asked.

## Is "1.250" in a supplier feed 1.25 or 1250?
- The feed says it (`pg_supplier_feed_price_mark()`): a price such as 12.5 shows the decimal mark; with none, a mark every price has before three digits is it. Read over the whole file in the scan (`price_seen` of the pull's state) before a price is written.
- 1250, as in every other currency, when a whole price stands beside it (950), a mark is repeated, the prices contradict each other, or the feed is in Iraqi dinars, which are written in thousands.
- 1.255 is no buy price: the product keeps its price, its stock follows, and the run's failed lines and the test pull's "Buy prices that are not taken" name it.
- A feed read a thousand times too high before is held at its next pull (under half of the last price) until a person accepts it.
- Fixed amount of the price rule is typed, so the site's mark decides (`pg_supplier_feed_typed_amount()`).

## What prints three decimals since then?
- The counter sale's empty boxes, a marketplace product's own price box, the amount in a gift card's e-mail, an ERP line's price in the Workspace.

## Which readers were changed, for whoever makes one of them?
- None of `pg_amount_typed_figure()`, `pg_parse_amount()`, `pg_pb_price_figure()`, `ws_command_parse_amount()`, `pg_normalize_amount()`. Changed: `pg_money_cell_refusal()`, `pg_products_import_price_read()` (only with `$comma`), `pg_return_amount_cents()`, `pg_supplier_feed_parse_amount()`.

Tests: `tests/three_decimal_typed_doors_test.php`.

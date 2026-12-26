---
name: typed-price-one-reading
description: Every box a shop price is typed in reads it through pg_amount_typed_figure() and refuses a third decimal (0.085, 1.085 on a point site): the doors, the refusal, files, /price, what is no price
module: order_currency, ecommerce, market_prices, form_payments
---

## How is 0.085 or 1.085 read where a price is typed?
- By one function, `pg_amount_typed_figure()`: one mark with three digits behind it is the decimal mark when it is the site's, or when the whole part is 0 or longer than three digits; else it groups thousands. So 1.085 is 1,085.00 on a Turkish site and a little over one on an English one; 0.085 and 0,085 are a fraction on every site.
- A third decimal other than 0 is refused: "Unit Price: 0.085 has more than two decimals.", never rounded (architect, 2026-12-25, `workflow/decisions-made-product-359.md`). Marks that make no amount (1.2.3, 1.234.56), words and digits of another script are "must be a number".
- Symptom before PR #20619: 0.085 was 85.00 in Unit Price, the variant table, the import and `/price`, and 0.09 in the bulk edits.

## Which function does a new door ask?
- `pg_money_fraction_refusal($label, $minor, $code, $stored, $typed)` with the text of the box, before it writes. It asks `pg_money_decimals_refusal()`, which serves every currency: the seven in thousandths and yen keep their own sentences ([[three-decimal-currencies]]).
- Without `$typed` a third decimal is not seen. An ERP box that keeps a finer price must therefore leave `$typed` out and ask `erp_price_decimals_refusal()`.
- `pg_amount_figure_minor()` turns the figure into hundredths by its digits: `round(1.255 * 100)` is 126 before PHP 8.4 and 125 since.

## Which doors ask it?
- Unit Price, Compare-at Price, Extra Shipping Cost, variant rows, list cells, a market's fixed price, both bulk edits, the Catalog Manager's quick price, `/price`, the record card's amount, marketplace own price and fixed part, shipping and zone rates, gift cards, store credit, donations, form fees, refunds, a container's cost.
- A price rule's amount with a third decimal is "Not a usable value; it is ignored."
- ERP amount boxes that ask `pg_money_fraction_refusal()` refuse it too. An ERP line's price keeps its own reader (`erp/erp-price-more-than-two-decimals.md`).

## A file?
- A plain figure with a point is a decimal there on every site. A third decimal leaves the row out by name, a formula's 1799.988 included; a workbook's 29.989999999999998 is 29.99. In a CSV written with a decimal comma 1,250 is one and a quarter.
- The importers of other shop systems (`includes/import/`) and supplier feeds still round to hundredths.

## What does the input mask send?
- `pg_money_box_mask()` takes six decimals, so the refusal can name what was typed, and leaves the box with two (`pgDecimals`, backend.src.js). Before, the box rounded or cut the third digit itself.
- A pasted figure takes the place of the box's, read by `pgTypedAmount()`; the library typed it into the old figure.
- Create and Edit Product stop the save on the page (`rowPriceProblem()`): the error page's "Go back" loses the variant rows.

## What does not follow it?
- Percentages, quantities, weights and rates. The offer editor, the counter sale's payment boxes and a flow's money box round in their scripts.

Tests: `tests/typed_price_one_reading_test.php` walks one list of figures through every product door.
